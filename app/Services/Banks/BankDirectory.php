<?php

namespace App\Services\Banks;

use App\Enums\DepositType;
use App\Models\Bank;
use App\Models\DepositRate;
use App\Support\Market;
use Illuminate\Support\Collection;

/**
 * A18 · Справочник банков для витрины: по каждому активному банку — лучшая ставка в ₸,
 * число вкладов с действующими ставками и какие типы вкладов есть. Источник — App\Support\Market.
 */
class BankDirectory
{
    public function __construct(private Market $market) {}

    /** @return Collection<int, array{best: ?DepositRate, offers: int, types: list<DepositType>}> по bank_id */
    public function stats(): Collection
    {
        // A205 · вклады и типы — все виды, лучшая ставка — по обычным вкладам (у Отбасы — по жилстройсбережениям, раз других нет)
        return $this->market->allRates()
            ->filter(fn ($r) => $r->product->bank?->status === 'active')
            ->groupBy(fn ($r) => $r->product->bank_id)
            ->map(fn (Collection $rates) => [
                'best' => ($rates->reject(fn ($r) => $r->product->kindEnum()->isSpecial())->whenEmpty(fn () => $rates))
                    ->filter(fn ($r) => $r->currency === ($r->product->bank->country?->currency ?? 'KZT'))->sortByDesc(fn ($r) => (float) $r->rate)->first(),
                'offers' => $rates->pluck('deposit_product_id')->unique()->count(),
                'types' => $rates->pluck('product.type')->unique(fn ($t) => $t->value)->sortBy(fn ($t) => $t->value)->values()->all(),
            ]);
    }

    public function for(Bank $bank): array
    {
        return $this->stats()->get($bank->id, ['best' => null, 'offers' => 0, 'types' => []]);
    }
}
