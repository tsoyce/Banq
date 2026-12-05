<?php

namespace App\Services\Ratings;

use App\Models\AuthorRating;
use App\Models\AuthorRatingEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A282 · Места предмета в авторских рейтингах — для блока на странице банка, карты, вклада, кредита, пакета, МПС и плюшки.
 * Только опубликованные рейтинги страны витрины, где у предмета есть итог.
 */
class AuthorPlaces
{
    /** @return Collection<int, array{rating: AuthorRating, entry: AuthorRatingEntry, of: int}> */
    public function for(Model $m): Collection
    {
        $type = AuthorSubjects::typeOf($m);
        if (! $type) {
            return collect();
        }
        $ids = AuthorRatingEntry::query()->where('rateable_type', $type)->where('rateable_id', $m->getKey())->whereNotNull('total')->pluck('author_rating_id');
        if ($ids->isEmpty()) {
            return collect();
        }

        return AuthorRating::query()->published()->forCountry()->whereIn('id', $ids)->ordered()->get()
            ->map(function (AuthorRating $r) use ($type, $m) {
                $ranked = $r->ranked();
                $entry = $ranked->first(fn ($e) => $e->rateable_type === $type && (int) $e->rateable_id === (int) $m->getKey());

                return $entry ? ['rating' => $r, 'entry' => $entry, 'of' => $ranked->count()] : null;
            })->filter()->values();
    }
}
