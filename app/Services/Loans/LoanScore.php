<?php

namespace App\Services\Loans;

use App\Models\Loan;
use Illuminate\Support\Collection;

/**
 * A81 · «Оценка Banq» кредита 1–5 — из данных, относительно кредитов того же вида в стране
 * (ипотеку сравниваем с ипотекой, а не с потребительским). Критерии: ставка, ГЭСВ, максимальная сумма,
 * максимальный срок, простота (без залога, без справок, онлайн, без поручителя, досрочно без штрафа).
 * Веса — config('banq.loans.score').
 */
final class LoanScore
{
    /** @var array<string, array{rate: array{0: float, 1: float}, eff: array{0: float, 1: float}, amount: float, term: float}> */
    private array $market = [];

    /** @param Collection<int, Loan> $loans — рынок (активные кредиты страны) */
    public function __construct(Collection $loans)
    {
        foreach ($loans->groupBy(fn (Loan $l) => $l->kind->value) as $kind => $group) {
            $rates = $group->map->baseRate()->filter(fn ($v) => $v !== null);
            $effs = $group->map(fn (Loan $l) => $l->effective_rate_from ?? $l->effective_rate_to)->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v);
            $this->market[$kind] = [
                'rate' => [(float) ($rates->min() ?? 0), (float) ($rates->max() ?? 0)],
                'eff' => [(float) ($effs->min() ?? 0), (float) ($effs->max() ?? 0)],
                'amount' => max(1.0, (float) $group->max(fn (Loan $l) => (float) $l->amount_max)),
                'term' => max(1.0, (float) $group->max('term_max')),
            ];
        }
    }

    /** @return array{score: float, parts: array<string, array{label: string, value: float, weight: float}>} */
    public function for(Loan $l): array
    {
        $m = $this->market[$l->kind->value] ?? ['rate' => [0, 0], 'eff' => [0, 0], 'amount' => 1.0, 'term' => 1.0];
        $low = fn (?float $v, array $range) => $v === null ? 0.4 : ($range[1] > $range[0] ? 1 - ($v - $range[0]) / ($range[1] - $range[0]) : 0.7);
        $eff = $l->effective_rate_from ?? $l->effective_rate_to;
        $ease = ($l->collateral === 'none' ? 0.35 : ($l->collateral === 'optional' ? 0.2 : 0))
            + ($l->income_proof ? 0 : 0.25) + ($l->online ? 0.2 : 0) + ($l->guarantor ? 0 : 0.1)
            + ($l->hasFeature('early_free') ? 0.1 : 0);

        $parts = [
            'rate' => ['Ставка', $low($l->baseRate(), $m['rate'])],
            'effective' => ['ГЭСВ — полная стоимость', $eff === null ? $low($l->baseRate(), $m['rate']) * 0.8 : $low((float) $eff, $m['eff'])],
            'amount' => ['Сумма', $l->amount_max === null ? 0.4 : (float) $l->amount_max / $m['amount']],
            'term' => ['Срок', $l->term_max === null ? 0.4 : $l->term_max / $m['term']],
            'ease' => ['Простота получения', $ease],
        ];

        $weights = config('banq.loans.score');
        $out = [];
        $sum = 0.0;
        foreach ($parts as $k => [$label, $v]) {
            $v = max(0.0, min(1.0, $v));
            $w = (float) ($weights[$k] ?? 0);
            $out[$k] = ['label' => $label, 'value' => round($v, 3), 'weight' => $w];
            $sum += $w * $v;
        }

        return ['score' => round(1 + 4 * $sum, 2), 'parts' => $out];
    }
}
