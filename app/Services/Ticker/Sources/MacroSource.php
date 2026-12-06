<?php

namespace App\Services\Ticker\Sources;

use App\Models\Country;
use App\Services\Macro\MacroIndicators;
use App\Services\Ticker\TickerSource;

/** A315 · Лента: ключевая ставка и инфляция страны (ЦБ или ручной ввод в админке). */
class MacroSource implements TickerSource
{
    public function __construct(private MacroIndicators $macro) {}

    public function label(): string { return 'Ставка и инфляция'; }

    public function hint(): string { return 'Ключевая ставка центробанка и годовая инфляция страны'; }

    public function group(?Country $country): ?array
    {
        $this->macro->ensureFresh($country);
        $board = $this->macro->board($country);
        $items = [];
        foreach (['key_rate', 'inflation'] as $k) {
            if ($i = $board['items'][$k] ?? null) {
                $items[] = ['label' => $i['label'], 'value' => number_format($i['value'], 2, ',', ' ').'%']; // без ▲▼: рост ставки или инфляции — не «зелёный»
            }
        }
        if (! $items) {
            return null;
        }

        return ['flag' => $country->code, 'title' => $board['source'], 'href' => $board['items']['key_rate']['url'] ?? null, 'items' => $items];
    }
}
