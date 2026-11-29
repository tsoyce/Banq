<?php

namespace App\Models;

use App\Enums\CardAudience;
use App\Enums\LoanKind;
use App\Services\Loans\LoanMath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A80 · Кредитная программа банка. Страна — через банк, суммы — в валюте страны банка.
 * Условия — текущий снимок (диапазоны «от … до»); история изменений — в журнале импорта (imports.log).
 */
class Loan extends Model
{
    public const COLLATERAL = ['none' => 'Без залога', 'optional' => 'Залог по желанию', 'required' => 'С залогом'];

    public const REPAYMENT = ['annuity' => 'Аннуитет — равными платежами', 'differentiated' => 'Дифференцированный — убывающими', 'both' => 'На выбор: аннуитет или дифференцированный'];

    protected $guarded = ['id'];

    protected $attributes = ['audience' => 'personal', 'collateral' => 'none', 'repayment' => 'annuity'];

    protected $casts = [
        'kind' => LoanKind::class,
        'audience' => CardAudience::class,
        'currencies' => 'array', 'features' => 'array', 'conditions' => 'array',
        'guarantor' => 'boolean', 'income_proof' => 'boolean', 'online' => 'boolean', 'is_active' => 'boolean',
        'amount_min' => 'decimal:2', 'amount_max' => 'decimal:2',
        'rate_from' => 'decimal:2', 'rate_to' => 'decimal:2', 'effective_rate_from' => 'decimal:2', 'effective_rate_to' => 'decimal:2',
        'issue_fee' => 'decimal:2', 'down_payment' => 'decimal:2',
        'term_min' => 'integer', 'term_max' => 'integer', 'age_from' => 'integer', 'age_to' => 'integer', 'sort' => 'integer',
    ];

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true)->whereHas('bank', fn ($b) => $b->where('status', 'active'));
    }

    /** Кредиты банков страны (null — текущая страна витрины). */
    public function scopeInCountry(Builder $q, Country|int|null $country = null): Builder
    {
        return $q->whereHas('bank', fn ($b) => $b->inCountry($country));
    }

    public function isBusiness(): bool
    {
        return $this->audience === CardAudience::Business;
    }

    public function hasFeature(string $f): bool
    {
        return in_array($f, $this->features ?? [], true);
    }

    public function sign(): string
    {
        return currency_symbol($this->currencies[0] ?? $this->bank?->country?->currency);
    }

    /** Ставка для расчёта платежа: «от», иначе «до». */
    public function baseRate(): ?float
    {
        $r = $this->rate_from ?? $this->rate_to;

        return $r === null ? null : (float) $r;
    }

    /** Подходит ли сумма и срок под условия программы (пустая граница — без ограничения). */
    public function fits(?float $amount, ?int $months): bool
    {
        return (! $amount || (($this->amount_min === null || $amount >= (float) $this->amount_min) && ($this->amount_max === null || $amount <= (float) $this->amount_max)))
            && (! $months || (($this->term_min === null || $months >= $this->term_min) && ($this->term_max === null || $months <= $this->term_max)));
    }

    /** Ежемесячный платёж (аннуитет) по ставке «от»; null — ставка не указана. */
    public function payment(float $amount, int $months): ?float
    {
        $rate = $this->baseRate();

        return $rate === null || $months < 1 || $amount <= 0 ? null : LoanMath::annuity($amount, $months, $rate);
    }

    public function noCollateral(): bool
    {
        return $this->collateral !== 'required';
    }

    // ── Подписи ────────────────────────────────────────────

    public function rateLabel(): string
    {
        return self::range($this->rate_from, $this->rate_to, fn ($v) => rate_format($v));
    }

    public function effectiveLabel(): string
    {
        return self::range($this->effective_rate_from, $this->effective_rate_to, fn ($v) => rate_format($v));
    }

    public function amountLabel(): string
    {
        return self::range($this->amount_min, $this->amount_max, fn ($v) => money_short((float) $v, $this->sign()));
    }

    public function termLabel(): string
    {
        return self::range($this->term_min, $this->term_max, fn ($v) => self::months((int) $v));
    }

    /** «36 мес.» / «5 лет» / «1,5 года». */
    public static function months(int $m): string
    {
        if ($m >= 12 && $m % 12 === 0) {
            $y = intdiv($m, 12);

            return $y.' '.plural($y, 'год', 'года', 'лет');
        }
        if ($m > 12 && $m % 6 === 0) {
            return str_replace('.', ',', (string) ($m / 12)).' года';
        }

        return $m.' мес.';
    }

    /** Диапазон словами: «от 14%», «до 5 лет», «14–25%», «—». */
    private static function range(mixed $from, mixed $to, callable $fmt): string
    {
        return match (true) {
            $from !== null && $to !== null && (float) $from === (float) $to => $fmt($from),
            $from !== null && $to !== null => 'от '.$fmt($from).' до '.$fmt($to),
            $from !== null => 'от '.$fmt($from),
            $to !== null => 'до '.$fmt($to),
            default => '—',
        };
    }

    /**
     * Три главные цифры для строки каталога: [подпись, значение, подсветить?].
     *
     * @return list<array{0: string, 1: string, 2: bool}>
     */
    public function keyFigures(): array
    {
        return [
            ['ставка', $this->rate_from !== null ? 'от '.rate_format($this->rate_from) : ($this->rate_to !== null ? rate_format($this->rate_to) : '—'), $this->rate_from !== null],
            ['сумма', $this->amount_max !== null ? 'до '.money_short((float) $this->amount_max, $this->sign()) : $this->amountLabel(), false],
            ['срок', $this->term_max !== null ? 'до '.self::months($this->term_max) : $this->termLabel(), false],
        ];
    }

    /** Цвет акцента: свой → цвет банка → фирменный. */
    public function accent(): string
    {
        return $this->color ?: $this->bank?->brand_color ?: '#10b981';
    }
}
