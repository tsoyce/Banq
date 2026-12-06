<?php

namespace App\Services\Macro\Providers;

use App\Services\Macro\Html;
use App\Services\Macro\MacroProvider;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * A312 · Национальный Банк Казахстана.
 * - Главная https://nationalbank.kz/ru — плашка «stats»: «9.2% Годовая инфляция», «5% Цель по инфляции», «15.75% Базовая ставка» (без дат);
 * - график решений https://nationalbank.kz/ru/news/grafik-prinyatiya-resheniy-po-bazovoy-stavke/rubrics/2365 —
 *   «27.10.2026 | 15,75 | 14,75-16,75»: даты, с которых действует ставка. Таблица правится вручную — разбор терпимый.
 */
class NbrkMacroProvider implements MacroProvider
{
    public const HOME = 'https://nationalbank.kz/ru';

    public const SCHEDULE = 'https://nationalbank.kz/ru/news/grafik-prinyatiya-resheniy-po-bazovoy-stavke/rubrics/2365';

    public function key(): string { return 'nbrk'; }

    public function short(): string { return 'НБРК'; }

    public function url(string $indicator): string
    {
        return $indicator === 'key_rate' ? self::SCHEDULE : self::HOME;
    }

    public function fetch(CarbonInterface $today): array
    {
        $home = Http::timeout(10)->retry(2, 500, throw: false)->get(self::HOME);
        if (! $home->successful()) {
            throw new RuntimeException('НБРК ответил HTTP '.$home->status());
        }
        $points = self::parseHome($home->body());

        try { // график с датами — по возможности; без него ставка с главной сохранится сегодняшним числом
            $res = Http::timeout(10)->retry(1, 500, throw: false)->get(self::SCHEDULE);
            $schedule = $res->successful() ? self::parseSchedule($res->body(), $today) : [];
        } catch (Throwable) {
            $schedule = [];
        }
        if ($schedule) {
            $points = array_values(array_filter($points, fn ($p) => $p['indicator'] !== 'key_rate'));
            array_push($points, ...$schedule);
        }

        return $points;
    }

    public static function parseHome(string $html): array
    {
        $x = Html::xpath($html);
        $map = ['годовая инфляция' => 'inflation', 'цель по инфляции' => 'inflation_target', 'базовая ставка' => 'key_rate'];
        $out = [];
        foreach ($x->query('//*[contains(concat(" ",normalize-space(@class)," ")," stats__item ")]') as $item) {
            $num = $x->query('.//*[contains(@class,"stats__number")]', $item)->item(0);
            $label = $x->query('.//*[contains(@class,"stats__label")]', $item)->item(0);
            $key = $label ? ($map[mb_strtolower(Html::text($label->textContent))] ?? null) : null;
            if ($key && $num && ($v = Html::number(Html::text($num->textContent))) !== null) {
                $out[] = ['indicator' => $key, 'value' => $v, 'date' => null];
            }
        }
        if (! $out) {
            throw new RuntimeException('НБРК: на главной не нашлось ставки и инфляции');
        }

        return $out;
    }

    /** Строки «дата | ставка» графика; будущие даты (решение объявлено, ставка ещё не действует) — тоже. */
    public static function parseSchedule(string $html, CarbonInterface $today): array
    {
        $out = [];
        foreach (Html::rows($html) as $r) {
            if (count($r) >= 2 && preg_match('/(\d{2})\.(\d{2})\.(\d{4})/', $r[0], $m) && ($v = Html::number($r[1])) !== null && $v > 0 && $v < 100) {
                $out["$m[3]-$m[2]-$m[1]"] = ['indicator' => 'key_rate', 'value' => $v, 'date' => "$m[3]-$m[2]-$m[1]"];
            }
        }
        ksort($out);

        return array_values($out);
    }
}
