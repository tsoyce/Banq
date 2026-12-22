<?php

namespace App\Services\Harvest;

use App\Models\Harvest;
use App\Models\HarvestSource;
use App\Services\Crawl\CrawlBlocked;
use App\Services\Crawl\Fetcher;
use App\Services\Exchange\DataExchange;
use App\Services\Exchange\ImportOptions;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * A103 · Сбор данных продуктов с проверкой человеком.
 *
 *   run(source)              — собрать пакет у источника и поставить в очередь (если есть изменения)
 *   queue(bundle, title, …)  — любой пакет обмена → предпросмотр (dry-run) → harvests.pending; без изменений — не ставится
 *   apply(harvest, userId)   — записать через движок обмена (source = parser, история — в imports)
 *   reject(harvest, userId)
 *
 * Ставки при применении не перезаписываются: движок обмена закрывает старую (valid_to) и открывает новую.
 */
class HarvestManager
{
    public function __construct(private Fetcher $fetcher, private DataExchange $exchange, private TableExtractor $tables) {}

    /** @return array{status: string, harvest: ?Harvest, error: ?string} */
    public function run(HarvestSource $source): array
    {
        $source->last_run_at = now();
        try {
            [$bundle, $urls] = $this->collect($source);
            $h = $this->queue($bundle, $source->name.' · '.now()->translatedFormat('j F Y'), $source->country?->code, $urls, $source);
            $status = $h ? 'pending' : 'unchanged';
            $source->forceFill(['last_status' => $status, 'last_error' => null])->save();

            return ['status' => $status, 'harvest' => $h, 'error' => null];
        } catch (CrawlBlocked $e) {
            $source->forceFill(['last_status' => 'blocked', 'last_error' => Str::limit($e->getMessage(), 490)])->save();

            return ['status' => 'blocked', 'harvest' => null, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            $source->forceFill(['last_status' => 'error', 'last_error' => Str::limit($e->getMessage(), 490)])->save();

            return ['status' => 'error', 'harvest' => null, 'error' => $e->getMessage()];
        }
    }

    /** @return array{0: array, 1: list<string>} пакет и адреса первоисточников */
    public function collect(HarvestSource $source): array
    {
        $cfg = (array) $source->config;

        return match ($source->kind) {
            'bundle' => (function () use ($source, $cfg) {
                $res = $this->fetcher->get($source->url, ['robots' => $source->respect_robots, 'accept' => '*/*']);
                $format = $cfg['format'] ?? null ?: $this->exchange->detect($res->body, parse_url($source->url, PHP_URL_PATH) ?: null);

                return [$this->withBank($this->exchange->parse($res->body, $format), $source), [$source->url]];
            })(),
            'table' => (function () use ($source, $cfg) {
                if (! $source->entity) {
                    throw new RuntimeException('у источника-таблицы не указана сущность (например, deposit_rates)');
                }
                $res = $this->fetcher->get($source->url, ['robots' => $source->respect_robots, 'accept' => 'text/html']);
                $rows = $this->tables->rows($res->body, $cfg);
                if (! $rows) {
                    throw new RuntimeException('в таблице нет строк');
                }

                return [$this->withBank($this->exchange->parse(json_encode([$source->entity => $rows]), 'json'), $source), [$source->url]];
            })(),
            'file' => (function () use ($source) {
                $path = $this->dataPath((string) $source->url);
                [$bundle, $meta] = $this->parseWithMeta(file_get_contents($path), basename($path));

                return [$bundle, $meta['sources']];
            })(),
            default => throw new RuntimeException('неизвестный вид источника: '.$source->kind),
        };
    }

    /**
     * Пакет с служебными ключами: «_sources» (адреса первоисточников), «_note», «_checked» (дата сверки) — у JSON.
     *
     * @return array{0: array, 1: array{sources: list<string>, note: ?string, checked: ?string}}
     */
    public function parseWithMeta(string $content, ?string $filename = null): array
    {
        $meta = ['sources' => [], 'note' => null, 'checked' => null];
        $json = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $content), true);
        if (is_array($json) && ! array_is_list($json)) {
            $meta = ['sources' => array_values(array_filter((array) ($json['_sources'] ?? []), 'is_string')), 'note' => $json['_note'] ?? null, 'checked' => $json['_checked'] ?? null];
            $json = array_filter($json, fn ($k) => ! str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_KEY);

            return [$this->exchange->parse(json_encode($json, JSON_UNESCAPED_UNICODE), 'json'), $meta];
        }

        return [$this->exchange->parse($content, null, null, $filename), $meta];
    }

    /** Пакет в database/data (без выхода за папку). */
    public function dataPath(string $relative): string
    {
        $root = realpath((string) config('banq.harvest.data_path'));
        $path = $root ? realpath($root.'/'.ltrim($relative, '/')) : false;
        if (! $root || ! $path || ! str_starts_with($path, $root.DIRECTORY_SEPARATOR) || ! is_file($path)) {
            throw new RuntimeException('файл пакета не найден в database/data: '.$relative);
        }

        return $path;
    }

    /** Список пакетов в database/data — для выбора в админке. */
    public function dataFiles(): array
    {
        $root = realpath((string) config('banq.harvest.data_path'));
        if (! $root) {
            return [];
        }
        $out = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (preg_match('/\.(json|ya?ml|csv|xlsx|xml|ndjson)$/i', $f->getFilename())) {
                $rel = ltrim(str_replace($root, '', $f->getPathname()), DIRECTORY_SEPARATOR);
                $out[$rel] = $rel;
            }
        }
        ksort($out);

        return $out;
    }

    /** Источник привязан к банку — строкам без bank подставить его код. */
    private function withBank(array $bundle, HarvestSource $source): array
    {
        if (! $source->bank) {
            return $bundle;
        }
        foreach ($bundle as $key => $rows) {
            if ($key === 'banks' || $key === 'countries') {
                continue;
            }
            foreach ($rows as $i => $row) {
                $bundle[$key][$i]['bank'] ??= $source->bank->code;
                $bundle[$key][$i]['country'] ??= $source->bank->country?->code;
            }
        }

        return $bundle;
    }

    /** Предпросмотр и очередь. null — изменений нет (или тот же пакет уже ждёт проверки). */
    public function queue(array $bundle, string $title, ?string $country = null, array $urls = [], ?HarvestSource $source = null, ?string $note = null): ?Harvest
    {
        $bundle = array_filter($bundle);
        if (! $bundle) {
            throw new RuntimeException('пакет пуст');
        }
        $json = json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $hash = hash('sha256', $json);
        if (Harvest::query()->pending()->where('bundle_hash', $hash)->exists()) {
            return null;
        }
        $report = $this->exchange->import($bundle, new ImportOptions(dryRun: true, country: $country, source: 'parser'));
        if (! $report->hasChanges() && ! $report->errors()) {
            return null;
        }
        $data = $report->toArray();
        $data['rows'] = array_slice(array_values(array_filter($data['rows'], fn ($r) => $r['action'] !== 'unchanged')), 0, 800);

        return Harvest::create([
            'harvest_source_id' => $source?->id, 'country_id' => $source?->country_id ?? ($country ? \App\Models\Country::query()->where('code', strtoupper($country))->value('id') : null),
            'title' => Str::limit($title, 195), 'status' => 'pending', 'bundle' => $json, 'bundle_hash' => $hash,
            'report' => $data, 'source_urls' => array_values(array_unique($urls)), 'note' => $note,
        ]);
    }

    /** Записать в каталог. Пакет перепроверяется настоящим импортом — каталог мог измениться с момента сбора. */
    public function apply(Harvest $h, ?int $userId): Harvest
    {
        if ($h->status !== 'pending') {
            throw new RuntimeException('сбор уже '.mb_strtolower(Harvest::STATUSES[$h->status] ?? $h->status));
        }
        $report = $this->exchange->import($h->bundleArray(), new ImportOptions(
            country: $h->country?->code, source: 'parser', userId: $userId, filename: 'harvest-'.$h->id.'.json', format: 'json',
            countryIds: app(\App\Support\AdminScope::class)->allowed(), // A590
        ));
        $data = $report->toArray();
        $data['rows'] = array_slice(array_values(array_filter($data['rows'], fn ($r) => $r['action'] !== 'unchanged')), 0, 800);
        $h->update(['status' => 'applied', 'reviewed_by' => $userId, 'reviewed_at' => now(), 'import_id' => $report->importId, 'report' => $data]);

        return $h;
    }

    public function reject(Harvest $h, ?int $userId, ?string $note = null): Harvest
    {
        $h->update(['status' => 'rejected', 'reviewed_by' => $userId, 'reviewed_at' => now(), 'note' => $note ?: $h->note]);

        return $h;
    }

    /** cron: все «созревшие» источники. */
    public function runDue(): array
    {
        return HarvestSource::query()->where('is_active', true)->get()->filter->isDue()
            ->mapWithKeys(fn (HarvestSource $s) => [$s->id => $this->run($s)])->all();
    }
}
