<?php

namespace App\Services\Loans;

/**
 * A81 · Кредитная математика: аннуитет, дифференцированный платёж, переплата, график по годам.
 * Тот же расчёт — в resources/js/app.js (Alpine.data loanCalc) (калькулятор на странице кредита) — держать в согласии.
 */
final class LoanMath
{
    /** Аннуитетный ежемесячный платёж: P·i / (1 − (1+i)^−n), i — месячная ставка. */
    public static function annuity(float $amount, int $months, float $ratePct): float
    {
        if ($months < 1) {
            return 0.0;
        }
        $i = $ratePct / 1200;

        return $i <= 0 ? $amount / $months : $amount * $i / (1 - (1 + $i) ** -$months);
    }

    /** Переплата за весь срок (сумма процентов). */
    public static function overpayment(float $amount, int $months, float $ratePct, string $method = 'annuity'): float
    {
        if ($method === 'differentiated') {
            // проценты на остаток: P·i·(n+1)/2
            return $amount * ($ratePct / 1200) * ($months + 1) / 2;
        }

        return self::annuity($amount, $months, $ratePct) * $months - $amount;
    }

    /** Первый и последний платёж дифференцированной схемы. @return array{0: float, 1: float} */
    public static function differentiated(float $amount, int $months, float $ratePct): array
    {
        $body = $amount / max(1, $months);
        $i = $ratePct / 1200;

        return [$body + $amount * $i, $body + $body * $i];
    }

    /**
     * График по годам: [год, тело, проценты, остаток на конец года].
     *
     * @return list<array{year: int, principal: float, interest: float, balance: float}>
     */
    public static function schedule(float $amount, int $months, float $ratePct, string $method = 'annuity'): array
    {
        $i = $ratePct / 1200;
        $pay = self::annuity($amount, $months, $ratePct);
        $body = $amount / max(1, $months);
        $balance = $amount;
        $out = [];
        for ($m = 1; $m <= $months; $m++) {
            $interest = $balance * $i;
            $principal = $method === 'differentiated' ? $body : $pay - $interest;
            $principal = min($principal, $balance);
            $balance -= $principal;
            $y = intdiv($m - 1, 12);
            $out[$y] ??= ['year' => $y + 1, 'principal' => 0.0, 'interest' => 0.0, 'balance' => 0.0];
            $out[$y]['principal'] += $principal;
            $out[$y]['interest'] += $interest;
            $out[$y]['balance'] = max(0.0, $balance);
        }

        return array_values($out);
    }
}
