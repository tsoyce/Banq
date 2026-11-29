<?php

namespace App\Admin\Resources;

use App\Admin\Resource;
use App\Enums\CardAudience;
use App\Enums\LoanKind;
use App\Models\Bank;
use App\Models\Loan;
use App\Support\AdminScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** A83 · Кредиты в админке: список с фильтрами (страна, банк, для кого, вид, пробелы), форма по группам, массовые действия, экспорт выбранного. */
class LoanResource extends Resource
{
    public function key(): string
    {
        return 'loans';
    }

    public function label(): string
    {
        return 'Кредиты';
    }

    public function singular(): string
    {
        return 'кредит';
    }

    public function model(): string
    {
        return Loan::class;
    }

    public function icon(): string
    {
        return 'loan';
    }

    public function exchangeEntity(): ?string
    {
        return 'loans';
    }

    public function countryScope(): ?string
    {
        return 'bank.country_id';
    }

    public function query(): Builder
    {
        return Loan::query()->with('bank.country');
    }

    public function search(): array
    {
        return ['name', 'slug', 'program', 'bank.name', 'bank.short_name', 'bank.code'];
    }

    public function defaultSort(): array
    {
        return ['updated_at', 'desc'];
    }

    public function filters(): array
    {
        return [
            'country' => ['label' => 'Страна', 'options' => fn () => app(AdminScope::class)->countryQuery()->pluck('name', 'id')->all(), 'apply' => fn ($q, $v) => $q->whereHas('bank', fn ($b) => $b->where('country_id', $v))],
            'bank' => ['label' => 'Банк', 'options' => fn () => Bank::query()->inCountry(request('country') ?: null)->orderBy('name')->get()->mapWithKeys(fn ($b) => [$b->id => $b->displayName()])->all(), 'apply' => fn ($q, $v) => $q->where('bank_id', $v)],
            'audience' => ['label' => 'Для кого', 'options' => collect(CardAudience::cases())->mapWithKeys(fn ($a) => [$a->value => $a->label()])->all(), 'apply' => fn ($q, $v) => $q->where('audience', $v)],
            'kind' => ['label' => 'Вид', 'options' => collect(LoanKind::cases())->mapWithKeys(fn ($k) => [$k->value => $k->label()])->all(), 'apply' => fn ($q, $v) => $q->where('kind', $v)],
            'active' => ['label' => 'На сайте', 'options' => ['1' => 'Активные', '0' => 'Скрытые'], 'apply' => fn ($q, $v) => $q->where('is_active', $v === '1')],
            'gaps' => ['label' => 'Пробелы', 'options' => ['rate' => 'Не указана ставка', 'effective' => 'Не указан ГЭСВ', 'limits' => 'Нет суммы или срока'], 'apply' => fn ($q, $v) => match ($v) {
                'rate' => $q->whereNull('rate_from')->whereNull('rate_to'),
                'effective' => $q->whereNull('effective_rate_from')->whereNull('effective_rate_to'),
                default => $q->where(fn ($w) => $w->whereNull('amount_max')->orWhereNull('term_max')),
            }],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Кредит', 'sort' => 'name', 'render' => fn (Loan $l) => self::html(
                '<span><b>'.e($l->name).'</b><span class="faint text-xs block">'.($l->bank?->country?->flagImg() ?? '').' '.e($l->bank?->displayName()).' · <span class="font-mono">'.e($l->slug).'</span></span></span>')],
            ['key' => 'kind', 'label' => 'Вид', 'sort' => 'kind', 'render' => fn (Loan $l) => self::html(e($l->kind?->label()).'<span class="faint text-xs block">'.e($l->audience?->label()).'</span>')],
            ['key' => 'rate_from', 'label' => 'Ставка', 'sort' => 'rate_from', 'render' => fn (Loan $l) => self::html('<span class="tabular">'.($l->rate_from === null && $l->rate_to === null ? '<span class="text-[var(--warn)] text-sm">не указана</span>' : e($l->rateLabel())).'</span>'
                .($l->effective_rate_from !== null ? '<span class="faint text-xs block">ГЭСВ '.e($l->effectiveLabel()).'</span>' : ''))],
            ['key' => 'amount_max', 'label' => 'Сумма', 'sort' => 'amount_max', 'render' => fn (Loan $l) => self::html('<span class="tabular">'.e($l->amountLabel()).'</span>')],
            ['key' => 'term_max', 'label' => 'Срок', 'sort' => 'term_max', 'render' => fn (Loan $l) => self::html('<span class="tabular">'.e($l->termLabel()).'</span>')],
            ['key' => 'is_active', 'label' => 'На сайте', 'sort' => 'is_active', 'render' => fn (Loan $l) => self::yesNo($l->is_active)],
        ];
    }

    public function fields(?Model $model = null): array
    {
        $money = fn ($name, $label, $group, $help = null) => ['name' => $name, 'label' => $label, 'type' => 'decimal', 'group' => $group, 'help' => $help, 'rules' => ['nullable', 'numeric', 'min:0']];
        $pct = fn ($name, $label, $group, $help = null) => ['name' => $name, 'label' => $label, 'type' => 'decimal', 'group' => $group, 'help' => $help, 'rules' => ['nullable', 'numeric', 'min:0', 'max:500']];
        $months = fn ($name, $label) => ['name' => $name, 'label' => $label, 'type' => 'number', 'group' => 'Сумма и срок', 'help' => 'в месяцах: 5 лет = 60', 'rules' => ['nullable', 'integer', 'min:1', 'max:600']];

        return [
            ['name' => 'bank_id', 'label' => 'Банк', 'type' => 'select', 'span' => 2, 'rules' => ['required', 'integer', 'exists:banks,id'],
                'options' => fn () => Bank::query()->with('country')->tap(fn ($q) => app(AdminScope::class)->apply($q, 'country_id', selection: false))->orderBy('country_id')->orderBy('name')->get()->mapWithKeys(fn ($b) => [$b->id => trim(($b->country?->flag ?? '').' '.$b->displayName().' · '.$b->code)])->all()],
            ['name' => 'name', 'label' => 'Название', 'rules' => ['required', 'string', 'max:160']],
            ['name' => 'kind', 'label' => 'Вид', 'type' => 'select', 'rules' => ['required', Rule::enum(LoanKind::class)], 'options' => collect(LoanKind::cases())->mapWithKeys(fn ($k) => [$k->value => $k->label().' — '.mb_strtolower($k->hint())])->all()],
            ['name' => 'slug', 'label' => 'Адрес на сайте', 'help' => 'пусто — из банка и названия', 'rules' => ['nullable', 'alpha_dash', 'max:160', Rule::unique('loans')->ignore($model)]],
            ['name' => 'audience', 'label' => 'Для кого', 'type' => 'select', 'help' => 'пусто — по виду (оборотный, инвестиционный, овердрафт → бизнесу)',
                'options' => collect(CardAudience::cases())->mapWithKeys(fn ($a) => [$a->value => $a->label()])->all()],
            ['name' => 'currencies', 'label' => 'Валюты', 'type' => 'list', 'help' => 'по одной в строке', 'placeholder' => "KZT\nUSD"],
            ['name' => 'program', 'label' => 'Госпрограмма', 'help' => '«Отбасы», «7-20-25», «Баспана Хит»…', 'rules' => ['nullable', 'string', 'max:255']],
            ['name' => 'is_active', 'label' => 'Показывать на сайте', 'type' => 'bool', 'default' => true],
            ['name' => 'online', 'label' => 'Заявка и выдача онлайн', 'type' => 'bool', 'default' => true],

            $money('amount_min', 'Сумма от', 'Сумма и срок'),
            $money('amount_max', 'Сумма до', 'Сумма и срок'),
            $months('term_min', 'Срок от, мес.'),
            $months('term_max', 'Срок до, мес.'),

            $pct('rate_from', 'Ставка от, % годовых', 'Ставка и комиссии', 'по ней считается платёж'),
            $pct('rate_to', 'Ставка до, % годовых', 'Ставка и комиссии'),
            $pct('effective_rate_from', 'ГЭСВ от, %', 'Ставка и комиссии', 'полная стоимость кредита'),
            $pct('effective_rate_to', 'ГЭСВ до, %', 'Ставка и комиссии'),
            $pct('issue_fee', 'Комиссия за выдачу, %', 'Ставка и комиссии'),
            ['name' => 'fee_note', 'label' => 'Прочие комиссии', 'group' => 'Ставка и комиссии', 'rules' => ['nullable', 'string', 'max:255']],
            ['name' => 'insurance', 'label' => 'Страховка', 'group' => 'Ставка и комиссии', 'rules' => ['nullable', 'string', 'max:255'], 'placeholder' => 'по желанию, снижает ставку на 2 п.п.'],

            ['name' => 'collateral', 'label' => 'Залог', 'type' => 'select', 'group' => 'Требования', 'options' => Loan::COLLATERAL, 'default' => 'none', 'rules' => ['required', Rule::in(array_keys(Loan::COLLATERAL))]],
            ['name' => 'collateral_note', 'label' => 'Что в залог', 'group' => 'Требования', 'rules' => ['nullable', 'string', 'max:255']],
            $pct('down_payment', 'Первоначальный взнос от, %', 'Требования'),
            ['name' => 'income_proof', 'label' => 'Нужна справка о доходе', 'type' => 'bool', 'group' => 'Требования', 'default' => true],
            ['name' => 'guarantor', 'label' => 'Нужен поручитель', 'type' => 'bool', 'group' => 'Требования'],
            ['name' => 'age_from', 'label' => 'Возраст от', 'type' => 'number', 'group' => 'Требования', 'rules' => ['nullable', 'integer', 'min:14', 'max:100']],
            ['name' => 'age_to', 'label' => 'Возраст до (на момент погашения)', 'type' => 'number', 'group' => 'Требования', 'rules' => ['nullable', 'integer', 'min:14', 'max:100']],

            ['name' => 'repayment', 'label' => 'Погашение', 'type' => 'select', 'group' => 'Погашение и выдача', 'options' => Loan::REPAYMENT, 'default' => 'annuity', 'rules' => ['required', Rule::in(array_keys(Loan::REPAYMENT))]],
            ['name' => 'early_repayment', 'label' => 'Досрочное погашение', 'group' => 'Погашение и выдача', 'rules' => ['nullable', 'string', 'max:255'], 'placeholder' => 'без комиссии с первого месяца'],
            ['name' => 'decision_time', 'label' => 'Срок решения', 'group' => 'Погашение и выдача', 'rules' => ['nullable', 'string', 'max:80'], 'placeholder' => 'за 15 минут'],
            ['name' => 'features', 'label' => 'Особенности', 'type' => 'checks', 'group' => 'Погашение и выдача', 'options' => config('banq.loans.features')],

            ['name' => 'color', 'label' => 'Цвет акцента', 'type' => 'color', 'group' => 'Оформление', 'help' => 'пусто — цвет банка', 'rules' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/']],
            ['name' => 'sort', 'label' => 'Порядок', 'type' => 'number', 'group' => 'Оформление', 'rules' => ['nullable', 'integer', 'min:0'], 'default' => 500],
            ['name' => 'source_url', 'label' => 'Страница на сайте банка', 'type' => 'url', 'group' => 'Оформление', 'span' => 2, 'rules' => ['nullable', 'url', 'max:255']],
            ['name' => 'description', 'label' => 'Описание', 'type' => 'textarea', 'group' => 'Оформление', 'rules' => ['nullable', 'string', 'max:10000']],
            ['name' => 'conditions', 'label' => 'Прочие условия (JSON)', 'type' => 'json', 'group' => 'Оформление', 'help' => '{"цель": "покупка жилья"}'],
        ];
    }

    public function defaults(Request $request): array
    {
        $bank = Bank::find($request->query('bank'));
        $kind = LoanKind::tryFrom((string) $request->query('kind')) ?? LoanKind::Consumer;

        return ['bank_id' => $bank?->id, 'currencies' => [$bank?->country?->currency ?? $this->adminCountry()?->currency ?? 'KZT'], 'kind' => $kind->value,
            'audience' => $request->query('audience', $kind->audience()->value), 'collateral' => $kind === LoanKind::Mortgage || $kind === LoanKind::Auto ? 'required' : 'none'];
    }

    public function saving(Model $m, array $data, Request $request): void
    {
        $m->sort ??= 500;
        if (! $request->filled('audience')) {
            $m->audience = $m->kind?->audience() ?? CardAudience::Personal;
        }
        if (! $m->slug) {
            $base = slug(Bank::find($m->bank_id)?->slug.'-'.$m->name);
            for ($i = 1, $s = $base; Loan::query()->where('slug', $s)->whereKeyNot($m->id)->exists(); $s = $base.'-'.++$i);
            $m->slug = $s;
        }
    }

    public function bulkActions(): array
    {
        return [
            'activate' => ['label' => 'Показать на сайте', 'run' => fn (Collection $m) => 'Показано: '.$m->each->update(['is_active' => true])->count()],
            'deactivate' => ['label' => 'Скрыть', 'run' => fn (Collection $m) => 'Скрыто: '.$m->each->update(['is_active' => false])->count()],
            ...parent::bulkActions(),
        ];
    }

    public function title(Model $m): string
    {
        return $m->name;
    }

    public function publicUrl(Model $m): ?string
    {
        return $m->is_active ? route('loans.show', $m) : null;
    }

    public function summary(): array
    {
        return ['Всего' => Loan::count(), 'Бизнесу' => Loan::where('audience', 'business')->count(), 'Ипотека' => Loan::where('kind', 'mortgage')->count(), 'Без ставки' => Loan::whereNull('rate_from')->whereNull('rate_to')->count()];
    }
}
