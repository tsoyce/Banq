<?php

namespace App\Services\Loans;

use App\Models\Loan;
use App\Services\Ratings\BankScore;

/**
 * A81 · Кредит в каталоге: модель + «Оценка Banq» (с разбивкой) + оценки банка
 * + расчёт под сумму и срок посетителя (null — не подходит по условиям или нет ставки).
 */
final class LoanOffer
{
    public function __construct(
        public readonly Loan $loan,
        public readonly float $score,
        public readonly array $parts,
        public readonly ?BankScore $bankScore,
        public readonly ?float $payment = null,
        public readonly ?float $overpayment = null,
        public readonly bool $fits = true,
    ) {}

    public function withCalc(?float $amount, ?int $months): self
    {
        $fits = $this->loan->fits($amount, $months);
        $pay = $fits && $amount && $months ? $this->loan->payment($amount, $months) : null;

        return new self($this->loan, $this->score, $this->parts, $this->bankScore, $pay, $pay === null ? null : $pay * $months - $amount, $fits);
    }
}
