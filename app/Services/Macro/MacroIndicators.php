<?php

namespace App\Services\Macro;

use App\Models\Country;
use App\Models\MacroRate;
use App\Support\SchedulerPulse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * A310 · Ключевая ставка и инфляция по странам.
 * - источник страны — config('banq.macro.providers')[код] (RU → ЦБ РФ, KZ → НБРК); у остальных — ручной ввод в админке;
 * - sync() складывает значения в macro_rates: датированные — upsert по дате, без даты — новой строкой, только если значение другое;
 * - board() — витрина: последнее действующее значение, изменение к прошлому другому, история, объявленное на будущее.
 * Обновляет cron (banq:macro-sync дважды в день); без cron — после ответа посетителю, не чаще раза в 6 часов.
 */
class MacroIndicators
{
    /** Показатели: ключ => [название, коротко]. Название ставки зависит от страны — label(). */
    public const INDICATORS = [
        'key_rate' => ['Ключевая ставка', 'Ставка'],
        'inflation' => ['Инфляция', 'Инфляция'],
        'inflation_target' => ['Цель по инфляции', 'Цель'],
    ];

    private array $boards = [];

    public function provider(?Country $country): ?MacroProvider
    {
        $class = $country ? (config('banq.macro.providers')[$country->code] ?? null) : null;

        return $class ? app($class) : null;
    }

    /** «Базовая ставка» в Казахстане, «Ключевая ставка» в России. */
    public function label(?Country $country, string $indicator): string
    {
        if ($indicator === 'key_rate' && $country && ($l = config('banq.macro.rate_labels')[$country->code] ?? null)) {
            return $l;
        }

        return self::INDICATORS[$indicator][0] ?? $indicator;
    }

    /** Подпись источника: «ЦБ РФ», центробанк из карточки страны или «вручную». */
    public function sourceName(?Country $country): ?string
    {
        return $this->provider($country)?->short() ?? $country?->centralBankName();
    }

    public function today(Country $country): Carbon
    {
        return Carbon::now($country->timezone ?: config('app.timezone'))->startOfDay();
    }

    /**
     * Забрать показатели и сохранить. Возвращает число новых или изменённых значений.
     *
     * @throws Throwable источник недоступен — статус записан, данные в базе не тронуты
     */
    public function sync(Country $country): int
    {
        $provider = $this->provider($country) ?? throw new \RuntimeException('Для страны '.$country->code.' нет источника ставки и инфляции');
        $today = $this->today($country);
        try {
            $points = $provider->fetch($today);
        } catch (Throwable $e) {
            $this->status($country, ['ok' => false, 'error' => $e->getMessage()]);
            Log::warning('A310 · ставка и инфляция: '.$country->code.' — '.$e->getMessage());
            throw $e;
        }

        $changed = DB::transaction(function () use ($points, $country, $provider, $today) {
            $n = 0;
            foreach ($points as $p) {
                if (! isset(self::INDICATORS[$p['indicator']])) {
                    continue;
                }
                $date = $p['date'] ?? null;
                if ($date === null) { // источник без даты: новое значение — с сегодняшнего дня, то же самое — не пишем
                    $last = MacroRate::query()->where('country_id', $country->id)->where('indicator', $p['indicator'])
                        ->whereDate('date', '<=', $today)->orderByDesc('date')->first();
                    if ($last && abs($last->value - $p['value']) < 0.0001) {
                        continue;
                    }
                    $date = $today->toDateString();
                }
                $row = MacroRate::query()->firstOrNew(['country_id' => $country->id, 'indicator' => $p['indicator'], 'date' => $date]);
                if ($row->exists && abs($row->value - $p['value']) < 0.0001) {
                    continue;
                }
                $row->fill(['value' => $p['value'], 'monthly' => (bool) ($p['monthly'] ?? false), 'source' => $provider->key()])->save();
                $n++;
            }

            return $n;
        });

        $this->status($country, ['ok' => true, 'count' => count($points), 'changed' => $changed]);
        unset($this->boards[$country->code]);

        return $changed;
    }

    /** Без cron: обновить после ответа посетителю, не чаще раза в N часов на страну. */
    public function ensureFresh(?Country $country): void
    {
        if (! $country || ! config('banq.macro.auto_refresh') || ! $this->provider($country) || ! SchedulerPulse::webRefreshAllowed()) {
            return;
        }
        if (! Cache::add('banq.macro.attempt.'.$country->code, true, now()->addHours((int) config('banq.macro.retry_hours', 6)))) {
            return;
        }
        defer(function () use ($country) {
            try {
                $this->sync($country);
            } catch (Throwable) {
                // статус записан; витрина покажет сохранённое
            }
        });
    }

    /**
     * Витрина страны: показатели, у которых есть значения. Пусто — блок не показывается.
     *
     * @return array{source: ?string, items: array<string, array{key: string, label: string, short: string, value: float, date: Carbon, monthly: bool,
     *               delta: ?float, since: ?Carbon, trend: list<float>, next: ?array{value: float, date: Carbon}, url: ?string, manual: bool}>}
     */
    public function board(?Country $country): array
    {
        if (! $country) {
            return ['source' => null, 'items' => []];
        }
        if (isset($this->boards[$country->code])) {
            return $this->boards[$country->code];
        }
        $today = $this->today($country);
        $provider = $this->provider($country);
        $rows = MacroRate::query()->where('country_id', $country->id)->orderBy('date')->get()->groupBy('indicator');
        $items = [];
        foreach (array_keys(self::INDICATORS) as $key) {
            /** @var Collection<int, MacroRate> $all */
            $all = $rows->get($key, collect());
            $past = $all->filter(fn (MacroRate $r) => $r->date->lte($today))->values();
            $last = $past->last();
            if (! $last) {
                continue;
            }
            $prev = $past->slice(0, -1)->reverse()->first(fn (MacroRate $r) => abs($r->value - $last->value) >= 0.0001);
            // «с какой даты» у ставки — первая строка текущего значения подряд (НБРК пишет и сохранения ставки)
            $start = $last;
            foreach ($past->slice(0, -1)->reverse() as $r) {
                if (abs($r->value - $last->value) >= 0.0001) {
                    break;
                }
                $start = $r;
            }
            $next = $all->first(fn (MacroRate $r) => $r->date->gt($today));
            $items[$key] = [
                'key' => $key, 'label' => $this->label($country, $key), 'short' => self::INDICATORS[$key][1],
                'value' => $last->value, 'date' => $last->monthly ? $last->date : $start->date, 'monthly' => $last->monthly,
                'delta' => $prev ? round($last->value - $prev->value, 3) : null, 'since' => $prev?->date,
                'trend' => $past->take(-12)->pluck('value')->all(),
                'next' => $next ? ['value' => $next->value, 'date' => $next->date] : null,
                'url' => $provider?->url($key) ?? ($country->central_bank['url'] ?? null),
                'manual' => $last->source === 'manual',
            ];
        }

        return $this->boards[$country->code] = ['source' => $this->sourceName($country), 'items' => $items];
    }

    /** Ручной ввод: значение показателя с даты (та же дата — исправление). */
    public function put(Country $country, string $indicator, float $value, string $date, bool $monthly = false, ?string $note = null): MacroRate
    {
        $row = MacroRate::query()->updateOrCreate(
            ['country_id' => $country->id, 'indicator' => $indicator, 'date' => Carbon::parse($date)->toDateString()],
            ['value' => $value, 'monthly' => $monthly, 'source' => 'manual', 'note' => $note],
        );
        unset($this->boards[$country->code]);

        return $row;
    }

    public function lastStatus(Country $country): ?array
    {
        return Cache::get('banq.macro.status.'.$country->code);
    }

    private function status(Country $country, array $status): void
    {
        Cache::forever('banq.macro.status.'.$country->code, $status + ['at' => now()->toIso8601String()]);
    }
}
