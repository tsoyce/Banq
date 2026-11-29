<?php

namespace App\Services\Loans;

use App\Enums\CardAudience;
use App\Enums\RatingKind;
use App\Models\Bank;
use App\Models\Loan;
use App\Services\Ratings\RatingBoard;
use Illuminate\Support\Collection;

/**
 * A81 · Витрина кредитов текущей страны: подбор по фильтрам и калькулятору, «Оценка Banq», счётчики, похожие.
 * Выборка одна на запрос (scoped), фильтры и сортировка — в памяти (как у карт, A33).
 */
class LoanCatalog
{
    private ?Collection $loans = null;

    private ?LoanScore $scorer = null;

    /** @var array<int, LoanOffer> */
    private array $offers = [];

    public function __construct(private RatingBoard $board) {}

    /** @return Collection<int, Loan> активные кредиты активных банков страны */
    public function all(): Collection
    {
        return $this->loans ??= Loan::query()->active()->inCountry()->with('bank.country')->orderBy('sort')->orderBy('name')->get();
    }

    public function offer(Loan $loan): LoanOffer
    {
        if (isset($this->offers[$loan->id])) {
            return $this->offers[$loan->id];
        }
        $this->scorer ??= new LoanScore($this->all()->isEmpty() ? collect([$loan]) : $this->all());
        ['score' => $score, 'parts' => $parts] = $this->scorer->for($loan);

        return $this->offers[$loan->id] = new LoanOffer($loan, $score, $parts, $loan->bank ? $this->board->for($loan->bank) : null);
    }

    /** @return Collection<int, LoanOffer> */
    public function search(LoanFilters $f): Collection
    {
        $q = $f->q ? mb_strtolower($f->q) : null;
        $amount = $f->calcAmount($this->currency());
        $term = $f->calcTerm();
        $list = $this->all()->filter(fn (Loan $l) => (! $f->audience || $l->audience === $f->audience)
            && (! $f->kinds || in_array($l->kind, $f->kinds, true))
            && (! $f->banks || in_array($l->bank->slug, $f->banks, true))
            && (! $f->features || ! array_diff($f->features, $l->features ?? []))
            && (! $f->currency || in_array($f->currency, $l->currencies ?? [], true))
            && (! $f->noCollateral || $l->collateral !== 'required')
            && (! $f->noIncome || ! $l->income_proof)
            && (! $f->online || $l->online)
            && (! $f->program || $l->program || $l->hasFeature('gov_program'))
            && (! $f->explicitCalc() || $l->fits($f->amount, $f->term))
            && (! $q || str_contains(mb_strtolower($l->name.' '.$l->bank->name.' '.$l->bank->short_name.' '.$l->program), $q))
        )->map(fn (Loan $l) => $this->offer($l)->withCalc($amount, $term));

        return $this->sort($list, $f->sort)->values();
    }

    /** @param Collection<int, LoanOffer> $list */
    public function sort(Collection $list, string $sort): Collection
    {
        $big = PHP_INT_MAX;

        return match ($sort) {
            'rate' => $list->sortBy(fn (LoanOffer $o) => [$o->loan->baseRate() ?? $big, -$o->score]),
            'payment' => $list->sortBy(fn (LoanOffer $o) => [$o->payment ?? $big, -$o->score]),
            'effective' => $list->sortBy(fn (LoanOffer $o) => [(float) ($o->loan->effective_rate_from ?? $o->loan->effective_rate_to ?? $big), -$o->score]),
            'amount' => $list->sortByDesc(fn (LoanOffer $o) => [(float) $o->loan->amount_max, $o->score]),
            'term' => $list->sortByDesc(fn (LoanOffer $o) => [(int) $o->loan->term_max, $o->score]),
            'bank' => $list->sortByDesc(fn (LoanOffer $o) => [$o->bankScore?->score(RatingKind::Objective) ?? 0, $o->score]),
            default => $list->sortByDesc(fn (LoanOffer $o) => [$o->fits ? 1 : 0, $o->score]),
        };
    }

    /** Основная валюта витрины для расчёта по умолчанию. */
    public function currency(): ?string
    {
        return country()?->currency ?? $this->all()->first()?->bank?->country?->currency;
    }

    /** @return array<string, int> вид → число кредитов (в выбранной аудитории; null — во всех) */
    public function kindCounts(?CardAudience $audience = null): array
    {
        return $this->all()->when($audience, fn ($all) => $all->where('audience', $audience))
            ->countBy(fn (Loan $l) => $l->kind->value)->all();
    }

    /** @return array<string, int> аудитория → число кредитов */
    public function audienceCounts(): array
    {
        return $this->all()->countBy(fn (Loan $l) => $l->audience->value)->all();
    }

    /** @return Collection<int, Bank> банки с кредитами (loans_here) */
    public function banks(?CardAudience $audience = null): Collection
    {
        return $this->all()->when($audience, fn ($all) => $all->where('audience', $audience))->groupBy('bank_id')->map(function (Collection $loans) {
            $b = $loans->first()->bank;
            $b->setAttribute('loans_here', $loans->count());

            return $b;
        })->sortBy(fn (Bank $b) => [$b->sort, $b->name])->values();
    }

    public function currencies(): array
    {
        $country = $this->all()->first()?->bank?->country;
        $all = $this->all()->flatMap(fn (Loan $l) => $l->currencies ?? [])->unique()->values()->all();

        return array_values(array_unique([...array_intersect($country?->currencyList() ?? [], $all), ...$all]));
    }

    /** Крупные цифры шапки: число программ, банков, лучшая ставка, без залога. */
    public function stats(?CardAudience $audience = null, array $kinds = []): array
    {
        $all = $this->all()->when($audience, fn ($c) => $c->where('audience', $audience))
            ->when($kinds, fn ($c) => $c->filter(fn (Loan $l) => in_array($l->kind, $kinds, true)))->values();

        return [
            'count' => $all->count(),
            'banks' => $all->pluck('bank_id')->unique()->count(),
            'unsecured' => $all->where('collateral', 'none')->count(),
            'best' => $all->filter(fn (Loan $l) => $l->baseRate() !== null)->sortBy(fn (Loan $l) => $l->baseRate())->first(),
        ];
    }

    /** @return Collection<int, Loan> того же вида и аудитории */
    public function peers(Loan $loan): Collection
    {
        return $this->all()->filter(fn (Loan $l) => $l->kind === $loan->kind && $l->audience === $loan->audience)->values();
    }

    /** @return Collection<int, LoanOffer> того же вида в других банках, лучшие по оценке */
    public function similar(Loan $loan, int $limit = 4): Collection
    {
        return $this->peers($loan)->where('bank_id', '!=', $loan->bank_id)
            ->map(fn (Loan $l) => $this->offer($l))->sortByDesc(fn (LoanOffer $o) => $o->score)->take($limit)->values();
    }

    /** Место среди кредитов того же вида и аудитории (1 — лучший). */
    public function rank(Loan $loan): ?int
    {
        $i = $this->peers($loan)->map(fn (Loan $l) => $this->offer($l))->sortByDesc(fn (LoanOffer $o) => $o->score)->pluck('loan.id')->values()->search($loan->id);

        return $i === false ? null : $i + 1;
    }
}
