<?php

namespace App\Services\Cards;

use App\Models\Card;
use App\Services\Ratings\BankScore;

/** A33 · Карта в каталоге: модель + «Оценка Banq» (с разбивкой) + оценки банка. */
final class CardOffer
{
    public function __construct(
        public readonly Card $card,
        public readonly float $score,
        public readonly array $parts,
        public readonly ?BankScore $bankScore,
    ) {}

    /**
     * A619 · Число для гравировки под выбранный порядок и подпись к нему: ['10%', 'Кэшбэк до 10% …'].
     *
     * @return array{0: ?string, 1: string}
     */
    public function figure(string $sort = 'score'): array
    {
        $c = $this->card;
        $short = fn (float $v) => $v >= 1_000_000 ? rtrim(rtrim(number_format($v / 1_000_000, 1, ',', ''), '0'), ',').' млн' : ($v >= 1000 ? number_format($v / 1000, 0, ',', '').' тыс' : number_format($v, 0, ',', ''));
        $sign = currency_symbol($c->bank?->country?->currency);

        return match ($sort) {
            'cashback' => (float) $c->cashback_max > 0 ? [percent_format($c->cashback_max), $c->cashback_note ?: 'Кэшбэк до '.percent_format($c->cashback_max)] : [null, 'Кэшбэк не указан'],
            'fee' => $c->yearlyFee() !== null ? [$c->yearlyFee() === 0.0 ? '0 '.$sign : number_format($c->yearlyFee(), 0, ',', ' ').' '.$sign, $c->fee_note ?: 'Обслуживание: '.$c->feeLabel()] : [null, 'Плата не указана'],
            'cash' => (float) $c->free_cash_limit > 0 ? [$short((float) $c->free_cash_limit), $c->cash_fee ?: 'Без комиссии до '.money_format($c->free_cash_limit).' в месяц'] : [null, $c->cash_fee ?: 'Лимит не указан'],
            'grace' => $c->grace_days ? [$c->grace_days.' дн', 'Без процентов до '.$c->grace_days.' дней'] : [null, 'Льготного периода нет'],
            'balance' => (float) $c->balance_rate > 0 ? [percent_format($c->balance_rate), percent_format($c->balance_rate).' годовых на остаток'] : [null, 'На остаток не начисляют'],
            // общий порядок: самое сильное число карты
            default => $c->kind === \App\Enums\CardKind::Credit && $c->grace_days ? $this->figure('grace')
                : ((float) $c->cashback_max > 0 ? $this->figure('cashback') : ($c->yearlyFee() !== null ? $this->figure('fee') : [null, $c->kind->label().' карта'])),
        };
    }
}
