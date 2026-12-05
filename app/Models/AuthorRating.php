<?php

namespace App\Models;

use App\Services\Ratings\AuthorSubjects;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A290 · Авторский рейтинг: заголовок, вид предмета, критерии с весами, шкала, оценки (AuthorRatingEntry).
 * Итог строки — взвешенное среднее заполненных критериев (score()), место — по итогу.
 */
class AuthorRating extends Model
{
    public const SCALES = [5 => 'из 5', 10 => 'из 10', 100 => 'из 100'];

    public const STATUSES = ['draft' => 'Черновик', 'published' => 'Опубликован'];

    protected $guarded = ['id'];

    protected $casts = ['criteria' => 'array', 'scale' => 'integer', 'published_at' => 'datetime', 'is_featured' => 'boolean', 'sort' => 'integer'];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected static function booted(): void
    {
        static::saving(function (AuthorRating $r) {
            $r->slug = $r->slug ?: (slug($r->title) ?: Str::random(8));
            if ($r->status === 'published' && ! $r->published_at) {
                $r->published_at = now();
            }
        });
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(AuthorRatingEntry::class);
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /** Для всех стран и для текущей страны витрины. */
    public function scopeForCountry(Builder $q, ?int $countryId = null): Builder
    {
        $id = $countryId ?? country()?->id;

        return $q->where(fn ($w) => $w->whereNull('country_id')->when($id, fn ($x) => $x->orWhere('country_id', $id)));
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderByDesc('is_featured')->orderBy('sort')->orderByDesc('published_at');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published' && $this->published_at && $this->published_at->lte(now());
    }

    /** @return list<array{key: string, label: string, weight: int, hint: ?string}> */
    public function criteriaList(): array
    {
        return array_values(array_filter(array_map(fn ($c) => [
            'key' => (string) ($c['key'] ?? ''), 'label' => (string) ($c['label'] ?? ''),
            'weight' => max(1, min(10, (int) ($c['weight'] ?? 1))), 'hint' => $c['hint'] ?? null,
        ], (array) $this->criteria), fn ($c) => $c['key'] !== '' && $c['label'] !== ''));
    }

    /** Итог по баллам критериев: взвешенное среднее заполненных, в шкале рейтинга; null — нет ни одного балла. */
    public function score(array $scores): ?float
    {
        $sum = 0.0;
        $weights = 0;
        foreach ($this->criteriaList() as $c) {
            $v = $scores[$c['key']] ?? null;
            if ($v === null || $v === '' || ! is_numeric($v)) {
                continue;
            }
            $sum += min($this->scale, max(0, (float) $v)) * $c['weight'];
            $weights += $c['weight'];
        }

        return $weights ? round($sum / $weights, $this->scale >= 100 ? 0 : 1) : null;
    }

    /** Доля веса критерия, % — для методики. */
    public function weightShare(string $key): int
    {
        $list = $this->criteriaList();
        $total = array_sum(array_column($list, 'weight')) ?: 1;
        $c = collect($list)->firstWhere('key', $key);

        return $c ? (int) round($c['weight'] * 100 / $total) : 0;
    }

    public function subjectMeta(): array
    {
        return AuthorSubjects::meta($this->subject);
    }

    /**
     * Строки рейтинга по местам: только видимые на сайте предметы с итогом (на витрине) или все (в админке).
     *
     * @return Collection<int, AuthorRatingEntry>
     */
    public function ranked(bool $publicOnly = true): Collection
    {
        $entries = $this->entries()->with('rateable')->get()
            ->filter(fn (AuthorRatingEntry $e) => $e->rateable && (! $publicOnly || ($e->total !== null && AuthorSubjects::isVisible($e->rateable))));
        $sorted = $entries->sortBy([fn ($a, $b) => ((float) $b->total <=> (float) $a->total) ?: strcmp(AuthorSubjects::name($a->rateable), AuthorSubjects::name($b->rateable))])->values();
        $place = 0;
        $prev = null;
        foreach ($sorted as $i => $e) {
            // одинаковый итог — одно место
            $place = $prev !== null && (float) $e->total === $prev ? $place : $i + 1;
            $e->place = $e->total === null ? null : $place;
            $prev = $e->total === null ? null : (float) $e->total;
        }

        return $sorted;
    }

    public function url(): string
    {
        return route('ratings.author.show', $this);
    }

    /** Балл для показа: «8,4», у шкалы 100 — целым. */
    public function fmt(?float $v): string
    {
        return score_format($v, $this->scale >= 100 ? 0 : 1);
    }

    /** Доля шкалы, % — ширина полоски. */
    public function percent(?float $v): int
    {
        return $v === null ? 0 : (int) round(min(1, max(0, $v / $this->scale)) * 100);
    }
}
