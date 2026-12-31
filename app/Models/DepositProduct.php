<?php

namespace App\Models;

use App\Enums\DepositKind;
use App\Enums\DepositType;
use App\Support\DepositTerms;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DepositProduct extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'type' => DepositType::class,
        'kind' => DepositKind::class, // A200
        'insured' => 'boolean',
        'early_rate' => 'decimal:3',
        'penalty_fee' => 'decimal:3',
        'penalty_days' => 'integer',
        'currencies' => 'array',
        'conditions' => 'array',
        'can_replenish' => 'boolean',
        'can_withdraw' => 'boolean',
        'online_opening' => 'boolean',
        'is_active' => 'boolean',
        'min_amount' => 'decimal:2',
        'max_amount' => 'decimal:2',
    ];

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function rates(): HasMany
    {
        return $this->hasMany(DepositRate::class);
    }

    public function currentRates(): HasMany
    {
        return $this->rates()->whereNull('valid_to');
    }

    /** A200 · Вид вклада (для записей без значения — обычный). */
    public function kindEnum(): DepositKind
    {
        return $this->kind instanceof DepositKind ? $this->kind : (DepositKind::tryFrom((string) $this->kind) ?? DepositKind::Standard);
    }

    /** A201 · Проценты прибавляются к вкладу (капитализация). null — неизвестно. */
    public function capitalized(): ?bool
    {
        return match ($this->interest_to) {
            'deposit' => true,
            'account' => false,
            default => null,
        };
    }

    /** A201 · «ежемесячно на вклад», «в конце срока». */
    public function interestLabel(): ?string
    {
        return DepositTerms::interest($this->interest_period, $this->interest_to);
    }

    /** A201 · Досрочное изъятие словами. */
    public function earlyLabel(): ?string
    {
        return DepositTerms::early($this->early_withdrawal, $this->early_rate === null ? null : (float) $this->early_rate, $this->penalty_days, $this->penalty_fee === null ? null : (float) $this->penalty_fee);
    }

    public function hasPenalty(): bool
    {
        return $this->early_withdrawal === 'penalty';
    }

    /** A608 · Пополнение и снятие — по условиям самого вклада: сберегательные бывают и с пополнением, подсказка типа их не знает. */
    public function operationsLabel(): string
    {
        return match (true) {
            $this->can_replenish && $this->can_withdraw => 'Снятие и пополнение',
            (bool) $this->can_replenish => 'Только пополнение',
            (bool) $this->can_withdraw => 'Только снятие',
            default => 'Без пополнения и снятия',
        };
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }
}
