<?php

namespace App\Services\Reviews;

use App\Models\Review;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * A90 · Отзывы на странице предмета: лента (новые / полезные, у банка — фильтр «о банке / о вкладах / о картах…»),
 * свой отзыв посетителя, народная оценка. Вызывается из BankController и из шаблона reviews/_block (страницы продуктов).
 */
class ReviewFeed
{
    public function __construct(private ReviewStats $stats) {}

    public function page(Model $target, ?Request $request = null): array
    {
        $request ??= request();
        $type = ReviewTargets::typeOf($target);
        $about = $type === 'bank' && ReviewTargets::has($request->query('about')) ? $request->query('about') : null;
        $user = $request->user();

        $base = $this->stats->scope(Review::query()->approved(), $type, $target->getKey());
        $reviews = (clone $base)->with(['user', 'bank', 'reviewable'])
            ->when($about, fn ($q) => $q->where('reviewable_type', $about))
            ->withExists(['voters as voted' => fn ($q) => $q->whereKey($user?->id ?? 0)])
            ->withExists(['reporters as reported' => fn ($q) => $q->whereKey($user?->id ?? 0)])
            ->orderByDesc($request->query('reviews') === 'helpful' ? 'helpful' : 'published_at')->orderByDesc('id')
            ->paginate(10, pageName: 'p')->withQueryString()->fragment('reviews');

        return [
            'reviewTarget' => $target,
            'reviewType' => $type,
            'reviews' => $reviews,
            'reviewStats' => $this->stats->for($target),
            'reviewAbout' => $about,
            // у банка — сколько отзывов о каждом виде (банк, вклады, карты…), для вкладок
            'reviewKinds' => $type === 'bank' ? (clone $base)->selectRaw('reviewable_type, count(*) as c')->groupBy('reviewable_type')->pluck('c', 'reviewable_type') : collect(),
            'mine' => $user ? Review::query()->about($target)->where('user_id', $user->id)->first() : null,
        ];
    }
}
