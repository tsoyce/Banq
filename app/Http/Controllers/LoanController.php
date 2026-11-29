<?php

namespace App\Http\Controllers;

use App\Enums\LoanKind;
use App\Models\Loan;
use App\Services\Loans\LoanCatalog;
use App\Services\Loans\LoanFilters;
use App\Support\CurrentCountry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** A84 · Витрина кредитов: каталог с фильтрами и калькулятором (fetch без перезагрузки), страница кредита с графиком платежей. */
class LoanController extends Controller
{
    public function __construct(private LoanCatalog $catalog) {}

    public function index(Request $request): View|Response
    {
        $filters = LoanFilters::fromRequest($request);
        $data = [
            'filters' => $filters,
            'offers' => $this->catalog->search($filters),
            'calcAmount' => $filters->calcAmount($this->catalog->currency()),
            'calcTerm' => $filters->calcTerm(),
            'kindCounts' => $this->catalog->kindCounts($filters->audience),
            'audienceCounts' => $this->catalog->audienceCounts(),
            'kinds' => LoanKind::for($filters->audience),
            'banks' => $this->catalog->banks($filters->audience),
            'currencies' => $this->catalog->currencies(),
            'stats' => $this->catalog->stats($filters->audience, $filters->kinds),
        ];

        if ($request->header('X-Partial') === 'results') {
            return response()->view('loans._results', $data);
        }

        return view('loans.index', $data);
    }

    public function show(Request $request, Loan $loan): View
    {
        abort_unless($loan->is_active && $loan->bank?->status === 'active', 404);
        $loan->load('bank.country');
        app(CurrentCountry::class)->set($loan->bank->country); // страница живёт в стране банка

        // калькулятор: из адреса (?amount=&term= — пришли из каталога), иначе середина условий программы
        $amount = (float) $request->query('amount') ?: $this->defaultAmount($loan);
        $term = (int) $request->query('term') ?: $this->defaultTerm($loan);

        return view('loans.show', [
            'loan' => $loan,
            'offer' => $this->catalog->offer($loan),
            'rank' => $this->catalog->rank($loan),
            'peers' => $this->catalog->peers($loan)->count(),
            'similar' => $this->catalog->similar($loan),
            'siblings' => $this->catalog->all()->where('bank_id', $loan->bank_id)->whereNotIn('id', [$loan->id])->values(),
            'fromBank' => $request->query('from') === 'bank',
            'calc' => ['amount' => $amount, 'term' => $term],
        ]);
    }

    private function defaultAmount(Loan $loan): float
    {
        $base = (float) (config('banq.loans.default_amount')[$loan->currencies[0] ?? $loan->bank->country?->currency ?? ''] ?? config('banq.loans.default_amount.*')) * $loan->kind->amountFactor();
        $min = (float) ($loan->amount_min ?? 0);
        $max = $loan->amount_max !== null ? (float) $loan->amount_max : null;

        return max($min, $max !== null ? min($max, $base) : $base);
    }

    private function defaultTerm(Loan $loan): int
    {
        return max($loan->term_min ?? 1, min($loan->term_max ?? 600, $loan->kind->defaultTerm()));
    }
}
