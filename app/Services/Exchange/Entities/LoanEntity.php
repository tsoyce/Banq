<?php

namespace App\Services\Exchange\Entities;

use App\Enums\CardAudience;
use App\Enums\LoanKind;
use App\Models\Loan;
use App\Services\Exchange\Concerns\ResolvesBank;
use App\Services\Exchange\Entity;
use App\Services\Exchange\ImportContext;
use App\Services\Exchange\RowError;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A82 · Кредиты в универсальном обмене (JSON/CSV/XLSX/XML/YAML, админка, CLI, API): ключ — slug, иначе банк + название + вид.
 * Можно вложить в банк: {"banks": [{"code": "BCC", "loans": [...]}]}.
 */
class LoanEntity extends Entity
{
    use ResolvesBank;

    public function key(): string
    {
        return 'loans';
    }

    public function countryPath(): ?string
    {
        return 'bank.country_id';
    }

    public function label(): string
    {
        return 'Кредиты';
    }

    public function description(): string
    {
        return 'Кредитные программы банков: потребительские, ипотека, авто, рефинансирование, под залог; бизнесу — оборотные, инвестиционные, овердрафт. '
            .'Ключ — slug; если его нет — bank (+country) + name (+kind). Суммы — в валюте страны банка, срок — в месяцах, ставки — % годовых.';
    }

    public function aliases(): array
    {
        return ['loan', 'кредит', 'кредиты', 'займы', 'loan_products'];
    }

    public function fields(): array
    {
        $features = implode(', ', array_keys(config('banq.loans.features')));
        $pct = fn (string $desc, array $aliases = [], $example = null) => ['decimal', 'desc' => $desc, 'rules' => 'numeric|min:0|max:500', 'aliases' => $aliases] + ($example === null ? [] : ['example' => $example]);

        return [
            'country' => ['ref', 'desc' => 'код страны банка (по умолчанию — страна импорта)', 'example' => 'KZ', 'aliases' => ['страна']],
            'bank' => ['ref', 'desc' => 'код, имя или алиас банка', 'example' => 'BCC', 'aliases' => ['банк', 'bank_code']],
            'slug' => ['string', 'desc' => 'ключ и URL; по умолчанию банк + название', 'example' => 'bcc-cash-loan', 'rules' => 'max:160|alpha_dash'],
            'name' => ['string', 'desc' => 'название программы (обязательно для новой)', 'example' => 'Кредит наличными', 'rules' => 'max:160', 'aliases' => ['название', 'программа']],
            'kind' => ['enum', 'values' => array_map(fn ($k) => $k->value, LoanKind::cases()), 'parse' => fn ($s) => LoanKind::fromLabel($s)?->value,
                'desc' => 'consumer — потребительский, mortgage — ипотека, auto — автокредит, refinance — рефинансирование, secured — под залог, working_capital — оборотный, investment — инвестиционный, overdraft — овердрафт; понимает русские подписи', 'example' => 'consumer', 'aliases' => ['вид', 'тип']],
            'audience' => ['enum', 'values' => array_map(fn ($a) => $a->value, CardAudience::cases()), 'parse' => fn ($s) => CardAudience::fromLabel($s)?->value,
                'desc' => 'personal — физлицам, business — бизнесу (юрлица, ИП). Пусто у новой — по виду (оборотный, инвестиционный, овердрафт → business)', 'example' => 'personal', 'aliases' => ['для кого', 'клиенты', 'аудитория']],
            'currencies' => ['list', 'example' => ['KZT'], 'aliases' => ['валюты', 'валюта']],
            'amount_min' => ['decimal', 'desc' => 'сумма от', 'example' => 100000, 'aliases' => ['сумма от']],
            'amount_max' => ['decimal', 'desc' => 'сумма до', 'example' => 7000000, 'aliases' => ['сумма до']],
            'term_min' => ['int', 'desc' => 'срок от, мес.', 'example' => 6, 'rules' => 'integer|min:1|max:600', 'aliases' => ['срок от']],
            'term_max' => ['int', 'desc' => 'срок до, мес.', 'example' => 60, 'rules' => 'integer|min:1|max:600', 'aliases' => ['срок до']],
            'rate_from' => $pct('ставка от, % годовых', ['ставка', 'ставка от'], 19.9),
            'rate_to' => $pct('ставка до, % годовых', ['ставка до']),
            'effective_rate_from' => $pct('ГЭСВ (полная стоимость) от, %', ['гэсв', 'гэсв от', 'пск'], 21.9),
            'effective_rate_to' => $pct('ГЭСВ до, %', ['гэсв до']),
            'issue_fee' => $pct('комиссия за выдачу, % суммы', ['комиссия']),
            'fee_note' => ['string', 'desc' => 'прочие комиссии словами', 'rules' => 'max:255'],
            'down_payment' => $pct('первоначальный взнос от, %', ['взнос', 'первоначальный взнос']),
            'collateral' => ['enum', 'values' => array_keys(Loan::COLLATERAL), 'desc' => 'none — без залога, optional — по желанию (ставка ниже), required — обязателен', 'example' => 'none',
                'parse' => fn ($s) => match (true) { (bool) preg_match('/^(без|нет|no)/u', mb_strtolower($s)) => 'none', (bool) preg_match('/(желан|опц|option)/u', mb_strtolower($s)) => 'optional', (bool) preg_match('/^(с |да|залог|yes|req)/u', mb_strtolower($s)) => 'required', default => null }, 'aliases' => ['залог']],
            'collateral_note' => ['string', 'desc' => 'что в залог', 'rules' => 'max:255'],
            'guarantor' => ['bool', 'desc' => 'нужен поручитель', 'aliases' => ['поручитель']],
            'income_proof' => ['bool', 'desc' => 'нужна справка о доходе', 'example' => false, 'aliases' => ['справка о доходе']],
            'age_from' => ['int', 'rules' => 'integer|min:14|max:100'],
            'age_to' => ['int', 'rules' => 'integer|min:14|max:100'],
            'repayment' => ['enum', 'values' => array_keys(Loan::REPAYMENT), 'desc' => 'annuity — равными платежами, differentiated — убывающими, both — на выбор', 'example' => 'annuity',
                'parse' => fn ($s) => match (true) { str_starts_with(mb_strtolower($s), 'аннуит') => 'annuity', str_starts_with(mb_strtolower($s), 'диффер') => 'differentiated', default => null }, 'aliases' => ['погашение']],
            'early_repayment' => ['string', 'desc' => 'досрочное погашение словами', 'rules' => 'max:255', 'aliases' => ['досрочно']],
            'insurance' => ['string', 'rules' => 'max:255', 'aliases' => ['страховка']],
            'decision_time' => ['string', 'desc' => '«за 15 минут»', 'rules' => 'max:80', 'aliases' => ['решение']],
            'online' => ['bool', 'desc' => 'заявка и выдача онлайн', 'example' => true, 'aliases' => ['онлайн']],
            'program' => ['string', 'desc' => 'госпрограмма или партнёрская программа', 'rules' => 'max:255', 'aliases' => ['госпрограмма']],
            'features' => ['list', 'desc' => 'особенности: '.$features, 'example' => ['early_free', 'to_card']],
            'color' => ['string', 'rules' => 'regex:/^#[0-9a-fA-F]{6}$/'],
            'description' => ['text'],
            'conditions' => ['json', 'desc' => 'прочие условия ключ → значение'],
            'source_url' => ['string', 'rules' => 'url|max:255', 'aliases' => ['источник', 'url']],
            'is_active' => ['bool'],
            'sort' => ['int'],
        ];
    }

    public function find(array $row, ImportContext $ctx): ?Model
    {
        if (isset($row['slug']) && ($l = Loan::query()->where('slug', $row['slug'])->first())) {
            return $l;
        }
        if (! isset($row['name'])) {
            return isset($row['slug']) ? null : throw new RowError('нужен slug или bank + name');
        }

        return Loan::query()->where('bank_id', $this->bank($row, $ctx)->id)->where('name', $row['name'])
            ->when($row['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))->first();
    }

    public function attributes(array $row, ImportContext $ctx, ?Model $existing): array
    {
        $bank = isset($row['bank']) ? $this->bank($row, $ctx) : ($existing?->bank ?? throw new RowError('нужен bank'));
        unset($row['country'], $row['bank']);
        if (! $existing) {
            $row['name'] ?? throw new RowError('для нового кредита нужен name');
            $row['kind'] ?? throw new RowError('для нового кредита нужен kind');
            $row['audience'] ??= LoanKind::from($row['kind'])->audience()->value;
            $row['slug'] ??= self::uniqueSlugFor(Loan::class, slug($bank->slug.'-'.$row['name']));
            $row['currencies'] ??= [$bank->country?->currency ?? 'KZT'];
        }
        foreach ([['rate_from', 'rate_to'], ['effective_rate_from', 'effective_rate_to'], ['amount_min', 'amount_max'], ['term_min', 'term_max']] as [$a, $b]) {
            $lo = $row[$a] ?? $existing?->{$a};
            $hi = $row[$b] ?? $existing?->{$b};
            if ($lo !== null && $hi !== null && (float) $lo > (float) $hi) {
                throw new RowError("{$a} больше {$b}");
            }
        }

        return ['bank_id' => $bank->id] + $row;
    }

    public function newModel(): Model
    {
        return new Loan;
    }

    public function rowLabel(array $row): string
    {
        return $row['slug'] ?? trim(($row['bank'] ?? '').' · '.($row['name'] ?? '?'), ' ·');
    }

    public function exportQuery(array $filters): Builder
    {
        return Loan::query()->with('bank.country')->orderBy('bank_id')->orderBy('sort')->orderBy('name')
            ->when($filters['country'] ?? null, fn ($q, $c) => $q->whereHas('bank.country', fn ($w) => $w->where('code', strtoupper($c))))
            ->when($filters['bank'] ?? null, fn ($q, $b) => $q->whereHas('bank', fn ($w) => $w->whereIn('code', array_map('strtoupper', (array) $b))));
    }

    public function toRow(Model $m): array
    {
        return ['country' => $m->bank?->country?->code, 'bank' => $m->bank?->code] + $this->exportFields($m);
    }
}
