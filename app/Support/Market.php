<?php

namespace App\Support;

use App\Enums\DepositType;
use App\Models\DepositRate;
use Illuminate\Support\Collection;
use Throwable;

/**
 * A13 · Срез рынка вкладов: действующие ставки, лидеры по типам.
 * Используется главной (HomeController) и бегущей строкой в шапке (layouts.app).
 * Кешируется на время запроса.
 */
class Market
{
    private ?Collection $rates = null;

    private ?Collection $all = null;

    // A21 · срез — по текущей стране витрины
    public function __construct(private CurrentCountry $country) {}

    /**
     * Действующие ставки активных продуктов, по убыванию.
     * A205 · только обычные вклады: образовательные, жилстройсбережения, ПДС и др. в «лучшую ставку рынка», бегущую строку и рейтинг не попадают.
     */
    public function rates(): Collection
    {
        return $this->rates ??= $this->allRates()->filter(fn ($r) => ! $r->product->kindEnum()->isSpecial())->values();
    }

    /** A205 · Действующие ставки всех видов вкладов (для счётчиков: сколько вкладов у банка). */
    public function allRates(): Collection
    {
        if ($this->all !== null) {
            return $this->all;
        }
        if (! Installation::isInstalled()) {
            return $this->all = collect();
        }

        try {
            return $this->all = DepositRate::query()->current()
                ->with('product.bank.country')
                ->whereHas('product', fn ($q) => $q->active()->whereHas('bank', fn ($b) => $b->inCountry($this->country->id())))
                ->orderByDesc('rate')
                ->get();
        } catch (Throwable) {
            return $this->all = collect();
        }
    }

    /** Лучшая ставка по каждому типу вклада. */
    public function leaders(): Collection
    {
        return collect(DepositType::cases())->map(fn (DepositType $type) => [
            'type' => $type,
            'rate' => $this->rates()->first(fn ($r) => $r->product->type === $type),
            'count' => $this->rates()->filter(fn ($r) => $r->product->type === $type)->count(),
        ]);
    }

    /** Топ: по одной ставке на пару «банк + тип». */
    public function top(int $limit = 8): Collection
    {
        return $this->rates()->unique(fn ($r) => $r->product->bank_id.'-'.$r->product->type->value)->take($limit)->values();
    }

    /** A616 · Сумма, под которую показываем лучшие ставки на главной (порог вклада не выше). */
    public const SAMPLE = 1_000_000;

    /**
     * A616 · Лучшие ставки по срокам: срок (мес.) => ставки, по одной на банк, по ГЭСВ. Ставки на разные сроки не смешиваются:
     * 18% на три месяца и 15% на год — не одно и то же. Ставки без срока (старая матрица) — только если сроков нет ни у кого (ключ 0).
     *
     * @return array<int, Collection<int, DepositRate>>
     */
    public function byTerm(int $limit = 6, array $terms = [3, 6, 12, 24]): array
    {
        $currency = $this->country->currency();
        $fit = $this->rates()->filter(fn ($r) => $r->currency === $currency
            && (float) $r->amount_from <= self::SAMPLE && ($r->amount_to === null || (float) $r->amount_to >= self::SAMPLE)
            && (float) $r->product->min_amount <= self::SAMPLE);
        $pick = fn (Collection $rates) => $rates->sortByDesc(fn ($r) => [(float) ($r->effective_rate ?? $r->rate), (float) $r->rate])
            ->unique(fn ($r) => $r->product->bank_id)->take($limit)->values();

        $out = [];
        foreach ($terms as $m) {
            $rates = $fit->where('term_months', $m);
            if ($rates->isNotEmpty()) {
                $out[$m] = $pick($rates);
            }
        }

        return $out ?: ($fit->isEmpty() ? [] : [0 => $pick($fit)]);
    }
}
