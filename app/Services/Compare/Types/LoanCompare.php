<?php

namespace App\Services\Compare\Types;

use App\Enums\RatingKind;
use App\Models\Loan;
use App\Services\Compare\CompareType;
use App\Services\Loans\LoanCatalog;
use App\Services\Ratings\RatingBoard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A86 · Кредиты в универсальном сравнении (/compare/loans): ставка и ГЭСВ, платёж и переплата под одну сумму и срок
 * (?amount=&term= — общие для всех колонок; по умолчанию — сумма и срок, подходящие всем), сумма, срок, требования, банк.
 */
class LoanCompare extends CompareType
{
    public function __construct(private RatingBoard $board, private LoanCatalog $catalog) {}

    public function key(): string { return 'loans'; }

    public function label(): string { return 'Кредиты'; }

    public function genitive(): string { return 'кредитов'; }

    public function forms(): array { return ['кредит', 'кредита', 'кредитов']; }

    public function icon(): string { return 'loan'; }

    public function store(): string { return 'loanCompare'; }

    public function storageKey(): string { return 'banq.loans.compare'; }

    public function catalogUrl(): string { return route('loans.index'); }

    public function hint(): string { return 'Ставка, ГЭСВ, платёж и переплата под одну сумму, срок, залог и требования, рейтинг банка'; }

    public function items(Collection $ids): Collection
    {
        return $this->ordered(Loan::query()->active()->whereIn('id', $ids)->with('bank.country')->get(), $ids);
    }

    public function stored(Collection $ids): Collection
    {
        return $this->ordered(Loan::query()->whereIn('id', $ids)->with('bank')->get(), $ids);
    }

    /** @param Loan $item */
    public function head(Model $item): array
    {
        return [
            'id' => $item->id, 'code' => $item->bank->mark(), 'color' => $item->accent(), 'name' => $item->name,
            'title' => $item->name, 'sub' => $item->bank->displayName().' · '.$item->kind->label(), 'url' => route('loans.show', $item), 'active' => (bool) $item->is_active,
        ];
    }

    /**
     * Сумма и срок расчёта: из адреса, иначе — общие для всех программ (наибольший минимум, не больше наименьшего максимума).
     *
     * @return array{0: float, 1: int}
     */
    public function calc(Collection $items): array
    {
        $req = request();
        $amount = (float) $req->query('amount');
        $term = (int) $req->query('term');
        if (! $amount) {
            $first = $items->first();
            $base = $first ? (float) (config('banq.loans.default_amount')[$first->currencies[0] ?? ''] ?? config('banq.loans.default_amount.*')) * $first->kind->amountFactor() : 1_000_000;
            $lo = (float) $items->max(fn (Loan $l) => (float) $l->amount_min);
            $hi = $items->map(fn (Loan $l) => $l->amount_max)->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v)->min();
            $amount = max($lo, $hi !== null ? min($hi, $base) : $base);
        }
        if (! $term) {
            $want = $items->first()?->kind->defaultTerm() ?? 36;
            $term = max((int) $items->max('term_min'), min((int) ($items->pluck('term_max')->filter()->min() ?? $want), $want));
        }

        return [$amount, max(1, $term)];
    }

    public function rows(Collection $items): array
    {
        [$amount, $term] = $this->calc($items);
        $sign = fn (Loan $l) => $l->sign();
        $pay = fn (Loan $l) => $l->fits($amount, $term) ? $l->payment($amount, $term) : null;
        $over = fn (Loan $l) => ($p = $pay($l)) === null ? null : $p * $term - $amount;
        $score = fn (Loan $l, RatingKind $k) => $this->board->for($l->bank)?->score($k);
        $rate = fn (?float $v) => $v === null ? '—' : rate_format($v);
        $features = config('banq.loans.features');
        $allFeatures = $items->flatMap(fn (Loan $l) => $l->features ?? [])->unique()->values();

        return [
            ['group' => 'Цена денег'],
            ['label' => 'Ставка от', 'value' => fn (Loan $l) => $rate($l->baseRate()), 'num' => fn (Loan $l) => $l->baseRate(), 'dir' => 'min', 'big' => true],
            ['label' => 'Ставка до', 'value' => fn (Loan $l) => $rate($l->rate_to === null ? null : (float) $l->rate_to), 'num' => fn (Loan $l) => $l->rate_to === null ? null : (float) $l->rate_to, 'dir' => 'min'],
            ['label' => 'ГЭСВ от', 'value' => fn (Loan $l) => $rate($l->effective_rate_from === null ? null : (float) $l->effective_rate_from), 'num' => fn (Loan $l) => $l->effective_rate_from === null ? null : (float) $l->effective_rate_from, 'dir' => 'min'],
            ['label' => 'Комиссия за выдачу', 'value' => fn (Loan $l) => $l->issue_fee === null ? '—' : percent_format($l->issue_fee), 'num' => fn (Loan $l) => $l->issue_fee === null ? null : (float) $l->issue_fee, 'dir' => 'min'],

            ['group' => 'Расчёт: '.money_short($amount, $items->first()?->sign()).' на '.Loan::months($term)],
            ['label' => 'Платёж в месяц', 'value' => fn (Loan $l) => ($p = $pay($l)) === null ? ($l->fits($amount, $term) ? '—' : 'не подходит') : money_format($p, $sign($l)), 'num' => $pay, 'dir' => 'min', 'big' => true],
            ['label' => 'Переплата', 'value' => fn (Loan $l) => ($o = $over($l)) === null ? '—' : money_format($o, $sign($l)), 'num' => $over, 'dir' => 'min'],

            ['group' => 'Сумма и срок'],
            ['label' => 'Сумма до', 'value' => fn (Loan $l) => $l->amount_max === null ? '—' : money_short((float) $l->amount_max, $sign($l)), 'num' => fn (Loan $l) => $l->amount_max === null ? null : (float) $l->amount_max, 'dir' => 'max'],
            ['label' => 'Сумма от', 'value' => fn (Loan $l) => $l->amount_min === null ? '—' : money_short((float) $l->amount_min, $sign($l)), 'small' => true],
            ['label' => 'Срок до', 'value' => fn (Loan $l) => $l->term_max ? Loan::months($l->term_max) : '—', 'num' => fn (Loan $l) => $l->term_max ?: null, 'dir' => 'max'],

            ['group' => 'Требования'],
            ['label' => 'Залог', 'value' => fn (Loan $l) => Loan::COLLATERAL[$l->collateral] ?? '—'],
            ['label' => 'Первоначальный взнос', 'value' => fn (Loan $l) => $l->down_payment === null ? '—' : 'от '.percent_format($l->down_payment), 'num' => fn (Loan $l) => $l->down_payment === null ? null : (float) $l->down_payment, 'dir' => 'min'],
            ['label' => 'Справка о доходе', 'value' => fn (Loan $l) => $l->income_proof ? 'нужна' : 'не нужна', 'num' => fn (Loan $l) => $l->income_proof ? 0 : 1, 'dir' => 'max'],
            ['label' => 'Поручитель', 'value' => fn (Loan $l) => $l->guarantor ? 'нужен' : 'не нужен'],
            ['label' => 'Онлайн', 'value' => fn (Loan $l) => $l->online ? '✓' : '—', 'num' => fn (Loan $l) => $l->online ? 1 : 0, 'dir' => 'max'],
            ['label' => 'Решение', 'value' => fn (Loan $l) => $l->decision_time ?: '—', 'small' => true],
            ['label' => 'Досрочное погашение', 'value' => fn (Loan $l) => $l->early_repayment ?: '—', 'small' => true],
            ...$allFeatures->map(fn ($f) => ['label' => $features[$f] ?? $f, 'value' => fn (Loan $l) => $l->hasFeature($f) ? '✓' : '—', 'num' => fn (Loan $l) => $l->hasFeature($f) ? 1 : 0, 'dir' => 'max', 'small' => true])->all(),

            ['group' => 'Оценка и банк'],
            ['label' => 'Оценка Banq', 'value' => fn (Loan $l) => score_format($this->catalog->offer($l)->score), 'num' => fn (Loan $l) => $this->catalog->offer($l)->score, 'dir' => 'max'],
            ['label' => 'Объективный рейтинг банка', 'value' => fn (Loan $l) => score_format($score($l, RatingKind::Objective)), 'num' => fn (Loan $l) => $score($l, RatingKind::Objective), 'dir' => 'max'],
            ['label' => 'Народный рейтинг банка', 'value' => fn (Loan $l) => score_format($score($l, RatingKind::People)), 'num' => fn (Loan $l) => $score($l, RatingKind::People), 'dir' => 'max'],
        ];
    }

    public function note(): ?string
    {
        return 'Платёж — аннуитет по ставке «от» без страховок и комиссий; сумму и срок расчёта можно поменять в адресе (?amount=…&term=…, срок — в месяцах). Полная стоимость кредита — ГЭСВ.';
    }

    /** A441 · «Добавить» на странице сравнения. */
    protected function pickQuery(): ?Builder
    {
        return Loan::query()->active()->inCountry()->with('bank.country')->orderBy('sort')->orderBy('name');
    }
}
