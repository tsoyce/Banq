<?php

namespace App\Services\Loans;

use App\Enums\CardAudience;
use App\Enums\LoanKind;
use App\Services\Cards\CardFilters;
use Illuminate\Http\Request;

/**
 * A81 · Фильтры каталога кредитов — в URL: ?audience=business&kind[]=mortgage&amount=25000000&term=180&nocollateral=1&sort=payment.
 * Сумма и срок — калькулятор каталога: заданы посетителем → остаются только подходящие программы;
 * не заданы → платёж считается по сумме и сроку по умолчанию (валюта страны × вид), неподходящие не скрываются.
 */
final class LoanFilters
{
    public const SORTS = [
        'score' => 'По оценке Banq',
        'rate' => 'По ставке',
        'payment' => 'По платежу',
        'effective' => 'По ГЭСВ',
        'amount' => 'По максимальной сумме',
        'term' => 'По сроку',
        'bank' => 'По рейтингу банка',
    ];

    /**
     * @param  list<LoanKind>  $kinds
     * @param  list<string>  $banks  slug банков
     * @param  list<string>  $features  ключи config('banq.loans.features')
     */
    public function __construct(
        public readonly ?CardAudience $audience = CardAudience::Personal,
        public readonly array $kinds = [],
        public readonly array $banks = [],
        public readonly array $features = [],
        public readonly ?string $currency = null,
        public readonly ?float $amount = null,
        public readonly ?int $term = null,
        public readonly bool $noCollateral = false,
        public readonly bool $noIncome = false,
        public readonly bool $online = false,
        public readonly bool $program = false,
        public readonly string $sort = 'score',
        public readonly ?string $q = null,
    ) {}

    public static function fromRequest(Request $r): self
    {
        $list = fn (string $k) => array_values(array_unique(array_filter(array_map('strval', (array) $r->query($k, [])))));
        $sort = (string) $r->query('sort', 'score');
        $amount = (float) preg_replace('/[^\d.]/', '', str_replace(',', '.', (string) $r->query('amount')));
        $term = (int) $r->query('term');

        return new self(
            audience: CardFilters::audienceFrom((string) $r->query('audience')),
            kinds: collect($list('kind'))->map(fn ($k) => LoanKind::tryFrom($k))->filter()->values()->all(),
            banks: $list('bank'),
            features: array_values(array_intersect($list('feature'), array_keys(config('banq.loans.features')))),
            currency: preg_match('/^[A-Z]{3}$/', $c = strtoupper((string) $r->query('currency'))) ? $c : null,
            amount: $amount > 0 ? min($amount, 1e13) : null,
            term: $term > 0 ? min($term, 600) : null,
            noCollateral: $r->boolean('nocollateral'),
            noIncome: $r->boolean('noincome'),
            online: $r->boolean('online'),
            program: $r->boolean('program'),
            sort: array_key_exists($sort, self::SORTS) ? $sort : 'score',
            q: trim((string) $r->query('q')) ?: null,
        );
    }

    public function hasKind(LoanKind $k): bool
    {
        return in_array($k, $this->kinds, true);
    }

    /** Один выбранный вид — от него сумма и срок по умолчанию. */
    public function kind(): ?LoanKind
    {
        return count($this->kinds) === 1 ? $this->kinds[0] : null;
    }

    /** Сумма для расчёта платежа: заданная или по умолчанию для валюты и вида. */
    public function calcAmount(?string $currency): float
    {
        if ($this->amount) {
            return $this->amount;
        }
        $map = config('banq.loans.default_amount');
        $base = (float) ($map[$this->currency ?? $currency ?? ''] ?? $map['*']);
        if ($this->audience === CardAudience::Business && ! $this->kind()) {
            $base *= 5;
        }

        return $base * ($this->kind()?->amountFactor() ?? 1.0);
    }

    public function calcTerm(): int
    {
        return $this->term ?? $this->kind()?->defaultTerm() ?? ($this->audience === CardAudience::Business ? 24 : 36);
    }

    /** Посетитель сам задал сумму или срок — неподходящие программы скрываются. */
    public function explicitCalc(): bool
    {
        return $this->amount !== null || $this->term !== null;
    }

    public function audienceParam(?CardAudience $a = null, bool $explicit = false): ?string
    {
        $a = func_num_args() ? $a : $this->audience;

        return match (true) {
            $a === null => 'all',
            $a === CardAudience::Personal && ! $explicit => null,
            default => $a->value,
        };
    }

    /** Параметры URL текущей подборки (+ замены). */
    public function query(array $override = []): array
    {
        $q = array_filter([
            'audience' => $this->audienceParam(), 'kind' => array_map(fn ($k) => $k->value, $this->kinds), 'bank' => $this->banks, 'feature' => $this->features,
            'currency' => $this->currency, 'amount' => $this->amount ? (int) round($this->amount) : null, 'term' => $this->term,
            'nocollateral' => $this->noCollateral ?: null, 'noincome' => $this->noIncome ?: null, 'online' => $this->online ?: null, 'program' => $this->program ?: null,
            'sort' => $this->sort === 'score' ? null : $this->sort, 'q' => $this->q,
        ]);

        return array_filter(array_replace($q, $override), fn ($v) => $v !== null && $v !== [] && $v !== '');
    }

    public function activeCount(): int
    {
        return count($this->kinds) + count($this->banks) + count($this->features) + ($this->currency ? 1 : 0)
            + ($this->amount ? 1 : 0) + ($this->term ? 1 : 0) + (int) $this->noCollateral + (int) $this->noIncome + (int) $this->online + (int) $this->program + ($this->q ? 1 : 0);
    }
}
