<?php

namespace App\Services\Autofill;

use App\Admin\Resource;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * A183 · Данные банка из открытых источников — по кнопке в форме банка, заполняются только пустые поля:
 * - по сайту: название, описание, фирменный цвет (theme-color), телефон, логотип (значок сайта сохраняется в public/uploads/banks);
 * - по названию — Wikidata (любая страна): официальное название, сайт, год основания, SWIFT, логотип с Wikimedia Commons;
 * - по БИН — справочник юрлиц Бюро нацстатистики Казахстана (stat.gov.kz): юридическое название, адрес, руководитель.
 * Всё без ключей и платных API; источник недоступен — понятная ошибка, форма не трогается.
 */
class BankLookup
{
    public const WIKIDATA = 'https://www.wikidata.org/w/api.php';

    public const KZ_BIN = 'https://old.stat.gov.kz/api/juridical/counter/api/';

    /** Чем бывает банк в Wikidata (P31): банк, финансовая организация, центральный банк. Подклассы ловим по SWIFT и совпадению сайта. */
    private const BANK_TYPES = ['Q22687', 'Q837171', 'Q66344'];

    public function __construct(private SiteProfile $site) {}

    /** @return array{values: array, message: string} */
    public function bySite(string $url): array
    {
        $p = $this->site->read($url);
        $values = array_filter([
            'website' => $p['origin'], 'name' => $p['name'], 'short_name' => $p['name'] && mb_strlen($p['name']) <= 40 ? $p['name'] : null,
            'description' => $p['description'] ? Str::limit($p['description'], 1000) : null,
            'brand_color' => $p['color'], 'phone' => $p['phones'][0] ?? null,
        ]);
        if ($p['icon'] && ($logo = $this->saveLogo($p['icon'], $p['name'] ?? FeedFinder::host($p['origin'])))) {
            $values['logo'] = $logo;
        }

        return ['values' => $values, 'message' => $values ? 'С сайта: '.self::list($values).'.' : 'На главной странице сайта нет ни названия, ни значка.'];
    }

    /** @return array{values: array, message: string} */
    public function byWikidata(string $query, ?string $website = null): array
    {
        $query = trim($query);
        if ($query === '') {
            throw new RuntimeException('Введите название банка');
        }
        $http = Http::timeout(12)->withUserAgent((string) config('banq.crawl.user_agent'));
        $ids = collect($http->get(self::WIKIDATA, ['action' => 'wbsearchentities', 'search' => $query, 'language' => 'ru', 'uselang' => 'ru', 'type' => 'item', 'limit' => 7, 'format' => 'json'])
            ->throw()->json('search', []))->pluck('id')->filter()->all();
        if (! $ids) {
            return ['values' => [], 'message' => 'В Wikidata не нашлось «'.$query.'».'];
        }
        $entities = $http->get(self::WIKIDATA, ['action' => 'wbgetentities', 'ids' => implode('|', $ids), 'props' => 'labels|claims', 'languages' => 'ru|en', 'format' => 'json'])
            ->throw()->json('entities', []);

        $host = $website ? FeedFinder::host($website) : null;
        $best = collect($ids)->map(fn ($id) => $entities[$id] ?? null)->filter()->map(function (array $e) use ($host) {
            $types = self::claims($e, 'P31');
            $site = self::claims($e, 'P856')[0] ?? null;
            $score = (array_intersect($types, self::BANK_TYPES) ? 3 : 0) + (self::claims($e, 'P2627') ? 2 : 0)
                + ($host && $site && FeedFinder::host($site) === $host ? 5 : 0);

            return ['e' => $e, 'score' => $score];
        })->filter(fn ($x) => $x['score'] > 0)->sortByDesc('score')->first();
        if (! $best) {
            return ['values' => [], 'message' => 'В Wikidata есть «'.$query.'», но не как банк — заполните вручную.'];
        }

        $e = $best['e'];
        $official = collect(self::claims($e, 'P1448', raw: true))->sortBy(fn ($v) => ($v['language'] ?? '') === 'ru' ? 0 : 1)->first();
        $year = (int) substr(ltrim((string) (self::claims($e, 'P571')[0] ?? ''), '+'), 0, 4);
        $values = array_filter([
            'name' => $e['labels']['ru']['value'] ?? $e['labels']['en']['value'] ?? null,
            'legal_name' => $official['text'] ?? null,
            'website' => self::claims($e, 'P856')[0] ?? null,
            'founded_year' => $year >= 1700 && $year <= 2100 ? $year : null,
            'swift' => strtoupper((string) (self::claims($e, 'P2627')[0] ?? '')) ?: null,
        ]);
        if ($file = self::claims($e, 'P154')[0] ?? null) {
            $logo = $this->saveLogo('https://commons.wikimedia.org/wiki/Special:FilePath/'.rawurlencode(str_replace(' ', '_', $file)).'?width=256', $values['name'] ?? $query);
            if ($logo) {
                $values['logo'] = $logo;
            }
        }

        return ['values' => $values, 'message' => 'Wikidata ('.$e['id'].'): '.($values ? self::list($values) : 'нет полезных данных').'.'];
    }

    /** @return array{values: array, message: string} */
    public function byKzBin(string $bin): array
    {
        $bin = preg_replace('/\D/', '', $bin);
        if (strlen($bin) !== 12) {
            throw new RuntimeException('БИН — 12 цифр');
        }
        $json = Http::timeout(12)->withUserAgent((string) config('banq.crawl.user_agent'))->acceptJson()
            ->get(self::KZ_BIN, ['bin' => $bin, 'lang' => 'ru'])->throw()->json();
        $o = $json['obj'] ?? null;
        if (! ($json['success'] ?? false) || ! is_array($o) || empty($o['name'])) {
            return ['values' => [], 'message' => 'В справочнике юрлиц stat.gov.kz такого БИН нет.'];
        }
        $extra = array_filter(['адрес: '.($o['katoAddress'] ?? ''), 'руководитель: '.($o['fio'] ?? '')], fn ($s) => ! str_ends_with($s, ': '));

        return ['values' => ['bin' => $bin, 'legal_name' => trim($o['name'])],
            'message' => 'stat.gov.kz: '.trim($o['name']).($extra ? ' · '.implode(' · ', $extra) : '').'.'];
    }

    /** Значения свойства Wikidata: строки / Q-идентификаторы / время; raw — значения как есть (для monolingualtext). */
    private static function claims(array $e, string $prop, bool $raw = false): array
    {
        return collect($e['claims'][$prop] ?? [])
            ->reject(fn ($c) => ($c['rank'] ?? '') === 'deprecated')
            ->map(fn ($c) => $c['mainsnak']['datavalue']['value'] ?? null)->filter()
            ->map(fn ($v) => $raw ? $v : (is_array($v) ? ($v['id'] ?? $v['time'] ?? $v['text'] ?? null) : $v))
            ->filter()->values()->all();
    }

    /** Скачать картинку логотипа в public/uploads/banks (до 1 МБ; SVG — только безопасный). */
    public function saveLogo(string $url, string $name): ?string
    {
        try {
            $this->site->fetcher()->guardUrl($url); // адрес значка берётся со страницы — не пускаем во внутреннюю сеть
            $res = Http::timeout(12)->withUserAgent((string) config('banq.crawl.user_agent'))->get($url);
            $body = $res->body();
            if ($res->failed() || $body === '' || strlen($body) > 1_000_000) {
                return null;
            }
            $type = strtolower(strtok((string) $res->header('Content-Type'), ';'));
            $ext = match (true) {
                str_contains($type, 'svg') || str_starts_with(ltrim($body), '<svg') || str_starts_with(ltrim($body), '<?xml') => 'svg',
                str_contains($type, 'png') || str_starts_with($body, "\x89PNG") => 'png',
                str_contains($type, 'webp') => 'webp',
                str_contains($type, 'jpeg') || str_starts_with($body, "\xFF\xD8") => 'jpg',
                str_contains($type, 'icon') || str_starts_with($body, "\x00\x00\x01\x00") => 'ico',
                default => null,
            };
            if (! $ext || ($ext === 'svg' && ! Resource::safeSvg($body))) {
                return null;
            }
            $dir = public_path('uploads/banks');
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $file = (Str::limit(Str::slug($name), 40, '') ?: 'bank').'-'.Str::lower(Str::random(6)).'.'.$ext;
            file_put_contents($dir.'/'.$file, $body);

            return '/uploads/banks/'.$file;
        } catch (Throwable) {
            return null;
        }
    }

    private static function list(array $values): string
    {
        $labels = ['website' => 'сайт', 'name' => 'название', 'short_name' => 'короткое имя', 'legal_name' => 'юр. название', 'description' => 'описание',
            'brand_color' => 'цвет', 'phone' => 'телефон', 'logo' => 'логотип', 'founded_year' => 'год основания', 'swift' => 'SWIFT', 'bin' => 'БИН'];

        return implode(', ', array_map(fn ($k) => $labels[$k] ?? $k, array_keys($values)));
    }
}
