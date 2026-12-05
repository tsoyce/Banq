<?php

namespace App\Http\Controllers;

use App\Models\AuthorRating;
use App\Models\Post;
use App\Support\Founder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A301 · Авторские рейтинги на витрине: список /ratings/author и рейтинг /ratings/author/{slug}. */
class AuthorRatingController extends Controller
{
    public function index(): View
    {
        $ratings = AuthorRating::query()->published()->forCountry()->ordered()->get()
            ->each(fn (AuthorRating $r) => $r->setRelation('top', $r->ranked()->take(3)));

        return view('ratings.author.index', ['ratings' => $ratings]);
    }

    public function show(Request $request, AuthorRating $rating): View
    {
        // черновик видят только админ и редактор — для предпросмотра
        abort_unless($rating->isPublished() || in_array($request->user()?->role, ['admin', 'editor'], true), 404);
        abort_if($rating->country_id && country() && $rating->country_id !== country()->id && $rating->isPublished(), 404);

        return view('ratings.author.show', [
            'rating' => $rating,
            'rows' => $rating->ranked(),
            'criteria' => $rating->criteriaList(),
            'others' => AuthorRating::query()->published()->forCountry()->whereKeyNot($rating->id)->ordered()->take(3)->get(),
            'author' => app(Founder::class)->user(),
            'posts' => Post::query()->published()->forCountry()->about($rating)->orderByDesc('published_at')->limit(3)->get(),
        ]);
    }
}
