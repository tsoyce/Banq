<?php

namespace App\Support;

/**
 * A201 · Справочники условий вклада: как часто и куда начисляют проценты, что будет при досрочном изъятии.
 * Значения — в deposit_products.interest_period / interest_to / early_withdrawal; общие для админки, обмена данными, фильтров и витрины.
 */
final class DepositTerms
{
    public const PERIODS = [
        'daily' => 'Ежедневно',
        'monthly' => 'Ежемесячно',
        'quarterly' => 'Раз в квартал',
        'yearly' => 'Раз в год',
        'end' => 'В конце срока',
    ];

    /** Сколько раз в год начисляют (для расчёта дохода); end — один раз за весь срок. */
    public const PER_YEAR = ['daily' => 365, 'monthly' => 12, 'quarterly' => 4, 'yearly' => 1];

    public const TO = [
        'deposit' => 'На вклад (капитализация)',
        'account' => 'На счёт или карту',
        'choice' => 'На выбор клиента',
    ];

    public const EARLY = [
        'keep_rate' => 'Без потери процентов',
        'reduced_rate' => 'Проценты пересчитают по пониженной ставке',
        'no_interest' => 'Без вознаграждения',
        'penalty' => 'Штрафная комиссия',
        'forbidden' => 'Досрочно забрать нельзя',
    ];

    /** Досрочное изъятие без штрафа: деньги не теряются, теряется максимум доход. */
    public const NO_PENALTY = ['keep_rate', 'reduced_rate', 'no_interest'];

    /** Как начисляют проценты — одной строкой: «ежемесячно на вклад», «в конце срока на счёт». */
    public static function interest(?string $period, ?string $to): ?string
    {
        $p = $period ? mb_strtolower(self::PERIODS[$period] ?? $period) : null;
        $t = match ($to) {
            'deposit' => 'на вклад',
            'account' => 'на счёт или карту',
            'choice' => 'на вклад или на счёт — на выбор',
            default => null,
        };

        return trim(($p ?? '').' '.($t ?? '')) ?: null;
    }

    /** Досрочное изъятие словами; $rate — ставка при пересчёте, $days/$fee — штраф (как у Halyk: раньше N дней — комиссия). */
    public static function early(?string $mode, ?float $rate = null, ?int $days = null, ?float $fee = null): ?string
    {
        if (! $mode) {
            return null;
        }

        return match ($mode) {
            'reduced_rate' => 'проценты пересчитают'.($rate !== null ? ' по ставке '.rate_format($rate) : ' по пониженной ставке'),
            'penalty' => trim(($days ? 'если забрать раньше '.$days.' '.plural($days, 'дня', 'дней', 'дней').' — ' : '')
                .'банк удержит комиссию'.($fee !== null ? ' '.rtrim(rtrim(number_format($fee, 3, ',', ''), '0'), ',').'% от суммы' : '')),
            default => mb_strtolower(self::EARLY[$mode] ?? $mode),
        };
    }
}
