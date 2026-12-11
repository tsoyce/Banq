<?php

namespace App\Services\Deposits;

use App\Models\DepositRate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A373 · Изменения ставок: новая действующая ставка, которая закрыла прежнюю с тем же ключом
 * (вклад, валюта, срок, порог суммы — как в DepositRateEntity::sameKey). Первая ставка вклада изменением не считается.
 * Два запроса на любой объём: новые ставки и их предшественники.
 */
class RateChanges
{
    /**
     * @param  array<int>|null  $productIds  null — все вклады
     * @return Collection<int, array{product: \App\Models\DepositProduct, currency: string, term: ?int, amount_from: ?float, old: float, new: float, date: Carbon}>
     */
    public function since(Carbon $since, ?array $productIds = null, ?Carbon $until = null): Collection
    {
        if ($productIds === []) {
            return collect();
        }

        $fresh = DepositRate::query()->whereNull('valid_to')->where('created_at', '>=', $since)
            ->when($until, fn ($q) => $q->where('created_at', '<', $until))
            ->when($productIds !== null, fn ($q) => $q->whereIn('deposit_product_id', $productIds))
            ->with('product.bank')->get();
        if ($fresh->isEmpty()) {
            return collect();
        }

        $closed = DepositRate::query()->whereIn('deposit_product_id', $fresh->pluck('deposit_product_id')->unique())
            ->where('valid_to', '>=', $fresh->min('valid_from')->copy()->startOfDay())
            ->where('valid_to', '<=', $fresh->max('valid_from')->copy()->endOfDay()) // дата хранится с временем — сравниваем диапазоном
            ->get()->groupBy(fn ($r) => self::key($r).'|'.$r->valid_to->toDateString());

        return $fresh->map(function (DepositRate $r) use ($closed) {
            $old = $closed->get(self::key($r).'|'.$r->valid_from->toDateString())?->sortByDesc('valid_from')->first();
            if (! $old || (float) $old->rate === (float) $r->rate || ! $r->product) {
                return null;
            }

            return [
                'product' => $r->product, 'currency' => $r->currency, 'term' => $r->term_months,
                'amount_from' => $r->amount_from !== null ? (float) $r->amount_from : null,
                'old' => (float) $old->rate, 'new' => (float) $r->rate, 'date' => $r->valid_from,
            ];
        })->filter()->sortBy([fn ($a, $b) => $b['date'] <=> $a['date'], fn ($a, $b) => strcmp($a['product']->name, $b['product']->name), fn ($a, $b) => ($a['term'] ?? 0) <=> ($b['term'] ?? 0)])->values();
    }

    private static function key(DepositRate $r): string
    {
        return $r->deposit_product_id.'|'.$r->currency.'|'.($r->term_months ?? '-').'|'.($r->amount_from === null ? '-' : (float) $r->amount_from);
    }
}
