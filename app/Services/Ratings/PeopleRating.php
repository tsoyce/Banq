<?php

namespace App\Services\Ratings;

use App\Services\Reviews\ReviewStats;
use Illuminate\Support\Collection;

/**
 * A18 · Народный рейтинг банков — из одобренных модератором отзывов (оценка 1–5).
 * Итог — байесовское среднее: (C × m + Σоценок) / (C + n), где C = people_prior_weight, m = people_prior_mean.
 * Так банк с одним отзывом «5» не обгоняет банк с сотней отзывов «4,6».
 * A90 · Считает ReviewStats: в оценку банка входят отзывы о нём и о его продуктах (вклады, карты, пакеты).
 */
class PeopleRating
{
    public function __construct(private ReviewStats $stats) {}

    /**
     * @return Collection<int, array{score: float, avg: float, count: int, dist: array<int, int>}> по bank_id
     */
    public function all(): Collection
    {
        return $this->stats->board('bank');
    }

    public function forget(): void
    {
        $this->stats->forget();
    }
}
