<?php

namespace App\Http\Controllers;

use App\Enums\RatingKind;
use App\Models\Bank;
use App\Services\Banks\BankDirectory;
use App\Services\Cards\CardCatalog;
use App\Services\Loans\LoanCatalog;
use App\Services\Deposits\DepositCatalog;
use App\Services\Deposits\DepositFilters;
use App\Services\Ratings\BankScore;
use App\Services\Ratings\ObjectiveRating;
use App\Services\Ratings\RatingBoard;
use App\Support\CurrentCountry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A18 · Витрина банков: каталог /banks и страница банка /banks/{slug}
 * (о банке, все вклады, лучшие ставки, три рейтинга, отзывы).
 */
class BankController extends Controller
{
    public const SORTS = ['objective' => 'По рейтингу', 'people' => 'Народный', 'rate' => 'По ставке', 'name' => 'По алфавиту'];

    public function __construct(private RatingBoard $board, private BankDirectory $directory) {}

    public function index(Request $request): View|RedirectResponse
    {
        if ($canonical = self::canonicalQuery($request)) {
            return redirect()->to($canonical, 301);
        }
        $sort = array_key_exists($request->query('sort'), self::SORTS) ? $request->query('sort') : 'objective';
        $stats = $this->directory->stats();
        $q = trim((string) $request->query('q'));

        $scores = $this->board->all()
            ->when($q !== '', fn ($c) => $c->filter(fn (BankScore $s) => str_contains(
                Bank::normalize(implode(' ', [$s->bank->name, $s->bank->short_name, $s->bank->code, ...($s->bank->aliases ?? [])])),
                Bank::normalize($q),
            )));

        // A207 · тип организации и возможности: ?kind=housing, ?can[]=cards&can[]=salary
        $all = $this->board->all();
        $kindCounts = $all->countBy(fn (BankScore $s) => $s->bank->kindEnum()->value);
        $kind = \App\Enums\BankKind::tryFrom((string) $request->query('kind'));
        $can = \App\Enums\BankFeature::list((array) $request->query('can', []));
        $scores = $scores
            ->when($kind, fn ($c) => $c->filter(fn (BankScore $s) => $s->bank->kindEnum() === $kind))
            ->when($can, fn ($c) => $c->filter(fn (BankScore $s) => collect($can)->every(fn ($f) => $s->bank->hasFeature($f))));

        $scores = match ($sort) {
            'name' => $scores->sortBy(fn (BankScore $s) => mb_strtolower($s->bank->displayName())),
            'rate' => $scores->sortByDesc(fn (BankScore $s) => (float) ($stats[$s->bank->id]['best']?->rate ?? 0)),
            'people' => $scores->sortBy(fn (BankScore $s) => [$s->rank(RatingKind::People) ?? PHP_INT_MAX, $s->bank->sort]),
            default => $scores->sortBy(fn (BankScore $s) => [$s->rank(RatingKind::Objective) ?? PHP_INT_MAX, $s->bank->sort]),
        };

        return view('banks.index', [
            'scores' => $scores->values(),
            'stats' => $stats,
            'sort' => $sort,
            'q' => $q,
            'leader' => $this->board->top(RatingKind::Objective, 1)->first(),
            'total' => $this->board->all()->count(),
            'kdifCount' => $this->board->all()->filter(fn (BankScore $s) => $s->bank->deposit_insured)->count(),
            'kind' => $kind,
            'can' => array_map(fn ($f) => $f->value, $can),
            'kindCounts' => $kindCounts,
        ]);
    }

    /**
     * A402 · Один адрес на один набор фильтров: возможности — без повторов и в порядке перечисления, сортировка по
     * умолчанию и неизвестные значения — без параметра. Иначе 8 возможностей давали 8! перестановок одного и того же
     * списка, и краулеры обходили их бесконечно. Адрес уже канонический — null, иначе — куда вести 301.
     */
    public static function canonicalQuery(Request $request): ?string
    {
        $raw = $request->query();
        $can = self::canonicalCan((array) ($raw['can'] ?? []));
        $sort = (string) ($raw['sort'] ?? '');
        $kind = \App\Enums\BankKind::tryFrom((string) ($raw['kind'] ?? ''))?->value;
        $want = array_filter([
            'sort' => array_key_exists($sort, self::SORTS) && $sort !== 'objective' ? $sort : null,
            'q' => trim((string) ($raw['q'] ?? '')) ?: null,
            'kind' => $kind,
            'can' => $can ?: null,
        ]);
        $have = array_intersect_key($raw, array_flip(['sort', 'q', 'kind', 'can']));
        if (isset($have['can']) && ! is_array($have['can'])) {
            $have['can'] = [$have['can']];
        }
        if (isset($have['can'])) {
            $have['can'] = array_values($have['can']);
        }
        ksort($want);
        ksort($have);
        if ($want == $have) {
            return null;
        }

        $prefix = $request->attributes->get(\App\Support\CountryUrl::ATTR); // A374 · /kz/banks остаётся /kz/banks
        $url = $prefix ? url($prefix.'/'.ltrim($request->path(), '/')) : $request->url();

        return $url.($want ? '?'.\Illuminate\Support\Arr::query($want) : '');
    }

    /** A402 · Возможности из адреса: только известные, без повторов, в порядке BankFeature::cases(). */
    public static function canonicalCan(array $values): array
    {
        $set = array_map(fn ($f) => $f->value, \App\Enums\BankFeature::list($values));

        return array_values(array_filter(array_map(fn ($f) => $f->value, \App\Enums\BankFeature::cases()), fn ($v) => in_array($v, $set, true)));
    }

    public function show(Request $request, Bank $bank, DepositCatalog $catalog, CardCatalog $cards): View
    {
        abort_unless($bank->isOpen(), 404);
        app(CurrentCountry::class)->set($bank->country); // A21 · страница живёт в стране банка
        $score = $this->board->for($bank);
        $filters = new DepositFilters(banks: [$bank->slug], sort: 'effective');
        $offers = $catalog->withTerms($catalog->search($filters), $filters); // A618

        return view('banks.show', [
            'bank' => $bank,
            'score' => $score,
            'stats' => $this->directory->for($bank),
            'offers' => $offers,
            'filters' => new DepositFilters,
            // A90 · отзывы о банке и его продуктах, свой отзыв, народная оценка; в форме — выбор предмета из продуктов банка
            ...app(\App\Services\Reviews\ReviewFeed::class)->page($bank, $request),
            'reviewOptions' => $this->reviewOptions($bank),
            'criteria' => ObjectiveRating::CRITERIA,
            'weights' => config('banq.ratings.objective_weights'),
            'totalRanked' => collect(RatingKind::cases())->mapWithKeys(fn ($k) => [$k->value => $this->board->top($k)->count()]),
            // A33 · карты и пакеты банка
            'cardOffers' => $cards->sort($cards->all()->where('bank_id', $bank->id)->map(fn ($c) => $cards->offer($c)), 'score')->values(),
            'packages' => $bank->servicePackages()->where('is_active', true)->with(['bank.country', 'cards'])->orderBy('sort')->orderBy('monthly_fee')->get(),
            // A85 · кредиты банка: сначала физлицам, внутри — по оценке
            'loanOffers' => ($loans = app(LoanCatalog::class))->sort($loans->all()->where('bank_id', $bank->id)->map(fn ($l) => $loans->offer($l)), 'score')
                ->sortBy(fn ($o) => $o->loan->isBusiness() ? 1 : 0)->values(),
        ]);
    }

    /** A90 · О чём можно написать на странице банка: сам банк и его открытые продукты (вид → [slug => название]). */
    private function reviewOptions(Bank $bank): array
    {
        return array_filter([
            'deposit' => $bank->depositProducts()->active()->orderBy('name')->pluck('name', 'slug')->all(),
            'card' => $bank->cards()->where('is_active', true)->orderBy('name')->pluck('name', 'slug')->all(),
            'package' => $bank->servicePackages()->where('is_active', true)->orderBy('name')->pluck('name', 'slug')->all(),
            'loan' => \App\Models\Loan::query()->where('bank_id', $bank->id)->where('is_active', true)->orderBy('name')->pluck('name', 'slug')->all(), // A94
        ]);
    }
}
