<?php

namespace App\Services\Macro;

use Carbon\CarbonInterface;

/**
 * A290 · Источник показателей центробанка одной страны (ставка, инфляция).
 * Новая страна = новый класс + строка в config('banq.macro.providers'). Без источника — только ручной ввод в админке.
 */
interface MacroProvider
{
    /** Ключ для macro_rates.source: cbr. */
    public function key(): string;

    /** «ЦБ РФ». */
    public function short(): string;

    /** Страница показателя на сайте центробанка. */
    public function url(string $indicator): string;

    /**
     * Значения показателей. `date` — с какой даты действует (ставка) или первый день месяца (инфляция за месяц);
     * null — источник даты не даёт (сохраняется сегодняшним числом и только если значение изменилось).
     *
     * @return list<array{indicator: string, value: float, date: ?string, monthly?: bool}>
     *
     * @throws \RuntimeException источник недоступен или ответ не разобран
     */
    public function fetch(CarbonInterface $today): array;
}
