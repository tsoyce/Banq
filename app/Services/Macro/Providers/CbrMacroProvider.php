<?php

namespace App\Services\Macro\Providers;

use App\Services\Macro\Html;
use App\Services\Macro\MacroProvider;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * A291 · Банк России. Две официальные таблицы:
 * - https://www.cbr.ru/hd_base/KeyRate/ — ключевая ставка по дням («04.12.2026 | 14,00»), берём даты смены;
 * - https://www.cbr.ru/hd_base/infl/ — по месяцам «10.2026 | ключевая | инфляция г/г | цель».
 */
class CbrMacroProvider implements MacroProvider
{
    public function key(): string { return 'cbr'; }

    public function short(): string { return 'ЦБ РФ'; }

    public function url(string $indicator): string
    {
        return $indicator === 'key_rate' ? 'https://www.cbr.ru/hd_base/KeyRate/' : 'https://www.cbr.ru/hd_base/infl/';
    }

    public function fetch(CarbonInterface $today): array
    {
        $key = $this->get('https://www.cbr.ru/hd_base/KeyRate/', $today->copy()->subDays(400)->format('d.m.Y'), $today->format('d.m.Y'));
        $infl = $this->get('https://www.cbr.ru/hd_base/infl/', $today->copy()->subMonths(13)->format('m.Y'), $today->format('m.Y'));

        return [...self::parseKeyRate($key), ...self::parseInflation($infl)];
    }

    private function get(string $url, string $from, string $to): string
    {
        $res = Http::timeout(10)->retry(2, 500, throw: false)
            ->get($url, ['UniDbQuery.Posted' => 'True', 'UniDbQuery.From' => $from, 'UniDbQuery.To' => $to]);
        if (! $res->successful()) {
            throw new RuntimeException('ЦБ РФ ответил HTTP '.$res->status());
        }

        return $res->body();
    }

    /** Дни со ставкой → только даты, когда она менялась (и самая ранняя в выборке). */
    public static function parseKeyRate(string $html): array
    {
        $days = [];
        foreach (Html::rows($html, '//table[contains(@class,"data")]') as $r) {
            if (count($r) >= 2 && preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $r[0], $m) && ($v = Html::number($r[1])) !== null) {
                $days["$m[3]-$m[2]-$m[1]"] = $v;
            }
        }
        if (! $days) {
            throw new RuntimeException('ЦБ РФ: в таблице ключевой ставки нет строк');
        }
        ksort($days);
        $out = [];
        $prev = null;
        foreach ($days as $date => $v) {
            if ($prev === null || abs($v - $prev) > 0.0001) {
                $out[] = ['indicator' => 'key_rate', 'value' => $v, 'date' => $date];
            }
            $prev = $v;
        }

        return $out;
    }

    public static function parseInflation(string $html): array
    {
        $out = [];
        foreach (Html::rows($html, '//table[contains(@class,"data")]') as $r) {
            if (count($r) < 3 || ! preg_match('/^(\d{2})\.(\d{4})$/', $r[0], $m)) {
                continue;
            }
            $date = "$m[2]-$m[1]-01";
            if (($v = Html::number($r[2])) !== null) {
                $out[] = ['indicator' => 'inflation', 'value' => $v, 'date' => $date, 'monthly' => true];
            }
            if (isset($r[3]) && ($t = Html::number($r[3])) !== null) {
                $out[] = ['indicator' => 'inflation_target', 'value' => $t, 'date' => $date, 'monthly' => true];
            }
        }
        if (! $out) {
            throw new RuntimeException('ЦБ РФ: в таблице инфляции нет строк');
        }

        return $out;
    }
}
