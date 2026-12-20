<?php

namespace App\Services\Reviews;

use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A90 · Народная оценка по одобренным отзывам: байесовское среднее (C × m + Σ) / (C + n), распределение 5→1,
 * средние по критериям, доля «рекомендую». Для банка — отзывы о нём и о всех его продуктах (bank_id),
 * для остального — о самом предмете. Один расчёт на запрос (scoped).
 */
class ReviewStats
{
    /** @var array<string, Collection> */
    private array $boards = [];

    /** @var array<string, array|null> */
    private array $single = [];

    /** A562 · одобренные отзывы страны витрины — одна выборка на запрос */
    private ?Collection $country = null;

    /** Оценка одного предмета или null, если одобренных отзывов нет. */
    public function for(Model $target): ?array
    {
        $type = ReviewTargets::typeOf($target);
        $key = $type.':'.$target->getKey();

        return $this->single[$key] ??= $this->aggregate($this->scope(Review::query()->approved(), $type, $target->getKey()), $type)->first();
    }

    /**
     * Рейтинг вида: все предметы с одобренными отзывами в стране витрины, лучшие сверху.
     *
     * @return Collection<int, array> по id предмета: score, avg, count, dist, criteria, recommend
     */
    public function board(string $type): Collection
    {
        if (isset($this->boards[$type])) {
            return $this->boards[$type];
        }
        $col = $type === 'bank' ? 'bank_id' : 'reviewable_id';
        // A562 · одна выборка отзывов страны на все виды предметов, а не запрос на вид (на /ratings их было пять)
        $this->country ??= Review::query()->approved()->inCountry()
            ->get(['id', 'score', 'criteria', 'recommend', 'reviewable_type', 'reviewable_id', 'bank_id']);
        $rows = $this->country->filter(fn ($r) => $r->{$col} !== null && ($type === 'bank' || $r->reviewable_type === $type));

        return $this->boards[$type] = $this->aggregate($rows, $type, $col)
            ->sortByDesc(fn ($s) => [$s['score'], $s['count']]);
    }

    /**
     * Лидеры вида — только предметы, открытые на сайте.
     *
     * @return Collection<int, array{model: Model, stats: array}>
     */
    public function leaders(string $type, ?int $limit = null): Collection
    {
        $board = $this->board($type);
        if ($board->isEmpty()) {
            return collect();
        }
        $class = ReviewTargets::meta($type)['class'];
        $models = ReviewTargets::visible($type, $class::query())->whereKey($board->keys())
            ->when(! in_array($type, ['bank', 'payment_system'], true), fn ($q) => $q->with('bank'))->get()->keyBy('id');
        $rows = $board->filter(fn ($s, $id) => $models->has($id))->map(fn ($s, $id) => ['model' => $models[$id], 'stats' => $s])->values();

        return $limit ? $rows->take($limit) : $rows;
    }

    /** Отзывы предмета: у банка — и о его продуктах. */
    public function scope(Builder $q, string $type, int|string $id): Builder
    {
        return match ($type) {
            'bank' => $q->where('bank_id', $id),
            // международный предмет — оценки страны витрины: Visa в Казахстане и в Узбекистане — разный опыт
            'payment_system' => $q->where('reviewable_type', $type)->where('reviewable_id', $id)->inCountry(),
            default => $q->where('reviewable_type', $type)->where('reviewable_id', $id),
        };
    }

    public function forget(): void
    {
        $this->boards = $this->single = [];
        $this->country = null;
    }

    /** @return Collection<int|string, array> */
    private function aggregate(Builder|Collection $q, string $type, string $group = '__all'): Collection
    {
        $C = (float) config('banq.ratings.people_prior_weight', 5);
        $m = (float) config('banq.ratings.people_prior_mean', 3.5);
        $criteria = array_keys(ReviewTargets::criteria($type));

        $rows = $q instanceof Collection ? $q : $q->get(array_values(array_unique(['id', 'score', 'criteria', 'recommend', 'reviewable_type', $group === '__all' ? 'id' : $group])));

        return $rows->groupBy(fn ($r) => $group === '__all' ? 0 : $r->{$group})->map(function (Collection $g) use ($C, $m, $criteria, $type) {
            $dist = array_fill_keys([5, 4, 3, 2, 1], 0);
            $crit = [];
            $rec = [0, 0];
            foreach ($g as $r) {
                $dist[max(1, min(5, (int) $r->score))]++;
                // критерии считаем только у отзывов о предмете этого вида (у банка — о самом банке)
                if ($r->reviewable_type === $type) {
                    foreach ($criteria as $k) {
                        if ($v = (int) ($r->criteria[$k] ?? 0)) {
                            $crit[$k][] = $v;
                        }
                    }
                }
                if ($r->recommend !== null) {
                    $rec[$r->recommend ? 0 : 1]++;
                }
            }
            $n = array_sum($dist);
            $sum = array_sum(array_map(fn ($s, $c) => $s * $c, array_keys($dist), $dist));
            $labels = ReviewTargets::criteria($type);

            return [
                'score' => round(($C * $m + $sum) / ($C + $n), 2),
                'avg' => round($sum / $n, 2),
                'count' => $n,
                'dist' => $dist,
                'criteria' => collect($crit)->mapWithKeys(fn ($v, $k) => [$labels[$k] => round(array_sum($v) / count($v), 1)])->all(),
                'recommend' => $rec[0] + $rec[1] ? (int) round($rec[0] / ($rec[0] + $rec[1]) * 100) : null,
            ];
        });
    }
}
