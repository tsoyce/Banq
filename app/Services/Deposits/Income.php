<?php

namespace App\Services\Deposits;

/**
 * A14 · Доход по вкладу. Если известна ГЭСВ — считаем по ней (она уже учитывает капитализацию),
 * иначе по номинальной ставке с ежемесячной капитализацией. Тот же расчёт — в resources/js/app.js (depositIncome).
 */
final class Income
{
    /**
     * A205 · $period — как часто начисляют (DepositTerms::PERIODS): daily — сложный процент по дням, end — простой за весь срок;
     * null — ежемесячно, как раньше. $capitalize = false — проценты уходят на счёт и не растут (простой процент).
     */
    public static function calc(float $amount, int $months, float $rate, ?float $effective = null, bool $capitalize = true, ?string $period = null): float
    {
        if ($amount <= 0 || $months <= 0) {
            return 0.0;
        }
        if ($effective !== null && $effective > 0) {
            return $amount * ((1 + $effective / 100) ** ($months / 12) - 1);
        }

        $perYear = \App\Support\DepositTerms::PER_YEAR[$period ?? 'monthly'] ?? null; // end → null: простой процент

        return $capitalize && $perYear
            ? $amount * ((1 + $rate / 100 / $perYear) ** ($perYear * $months / 12) - 1)
            : $amount * $rate / 100 * $months / 12;
    }
}
