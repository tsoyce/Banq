<?php

namespace App\Http\Controllers;

use App\Enums\RatingKind;
use App\Models\AuthorRating;
use App\Models\Review;
use App\Services\Banks\BankDirectory;
use App\Services\Ratings\ObjectiveRating;
use App\Services\Ratings\RatingBoard;
use App\Services\Reviews\ReviewStats;
use App\Services\Reviews\ReviewTargets;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A18 · Страница рейтингов /ratings: три вида рядом, сводная таблица, методика, свежие отзывы. A90 · + народный рейтинг продуктов. */
class RatingController extends Controller
{
    public function __invoke(Request $request, RatingBoard $board, BankDirectory $directory, ReviewStats $stats): View
    {
        $by = RatingKind::tryFrom((string) $request->query('by')) ?? RatingKind::Objective;

        return view('ratings.index', [
            'by' => $by,
            // A291 · авторские рейтинги — первыми: мнение автора первично
            'authorRatings' => AuthorRating::query()->published()->forCountry()->ordered()->take(3)->get()
                ->each(fn (AuthorRating $r) => $r->setRelation('top', $r->ranked()->take(3))),
            'authorRatingsTotal' => AuthorRating::query()->published()->forCountry()->count(),
            'tops' => collect(RatingKind::cases())->mapWithKeys(fn ($k) => [$k->value => $board->top($k, 5)]),
            'table' => $board->all()->sortBy(fn ($s) => [$s->rank($by) ?? PHP_INT_MAX, $s->bank->sort])->values(),
            'stats' => $directory->stats(),
            'criteria' => ObjectiveRating::CRITERIA,
            'weights' => config('banq.ratings.objective_weights'),
            'latest' => Review::query()->approved()->inCountry()->with(['bank', 'user', 'reviewable'])->latest('published_at')->take(4)->get(),
            'reviewsCount' => Review::query()->approved()->inCountry()->count(),
            // A90 · народный рейтинг продуктов: лидеры каждого вида (кроме банков — они в таблице выше)
            'peopleBoards' => collect(array_keys(ReviewTargets::TYPES))->reject(fn ($t) => $t === 'bank')
                ->mapWithKeys(fn ($t) => [$t => $stats->leaders($t, 3)]),
            'prior' => ['C' => config('banq.ratings.people_prior_weight'), 'm' => config('banq.ratings.people_prior_mean')],
        ]);
    }
}
