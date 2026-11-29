<?php

namespace App\Models;

use App\Support\CurrentCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * A100 · Новость из внешнего источника. На сайте — заголовок, анонс и ссылка на оригинал (полный текст не копируем).
 * status: pending (ждёт модерации) → published | rejected. Связи с банками/МПС — news_item_links (morph map публикаций).
 */
class NewsItem extends Model
{
    public const STATUSES = ['pending' => 'На проверке', 'published' => 'На сайте', 'rejected' => 'Отклонено'];

    protected $guarded = ['id'];

    protected $casts = ['flags' => 'array', 'topic_score' => 'integer', 'published_at' => 'datetime', 'moderated_at' => 'datetime', 'is_pinned' => 'boolean', 'clicks' => 'integer'];

    /** A230 · Причины спорности подписями. */
    public function flagLabels(): array
    {
        return \App\Services\News\NewsTriage::flagLabels($this->flags);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(NewsSource::class, 'news_source_id');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function banks(): MorphToMany
    {
        return $this->morphedByMany(Bank::class, 'linkable', 'news_item_links')->withPivot('is_auto');
    }

    public function paymentSystems(): MorphToMany
    {
        return $this->morphedByMany(PaymentSystem::class, 'linkable', 'news_item_links')->withPivot('is_auto');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where($q->qualifyColumn('status'), 'published');
    }

    public function scopePending(Builder $q): Builder
    {
        return $q->where($q->qualifyColumn('status'), 'pending');
    }

    /** Общие (без страны) + текущей страны витрины. */
    public function scopeForCountry(Builder $q, Country|int|null $country = null): Builder
    {
        $id = $country instanceof Country ? $country->id : ($country ?? app(CurrentCountry::class)->get()?->id);

        $col = $q->qualifyColumn('country_id');

        return $q->where(fn ($w) => $w->whereNull($col)->when($id, fn ($x) => $x->orWhere($col, $id)));
    }

    /** Лента витрины: на сайте, по стране, закреплённые сверху, затем свежие. */
    public function scopeFeed(Builder $q): Builder
    {
        return $q->published()->forCountry()->with('source')->orderByDesc('is_pinned')->orderByDesc('published_at')->orderByDesc('id');
    }

    /** Новости о сущности (банк, платёжная система). */
    public function scopeAbout(Builder $q, Model $model): Builder
    {
        $type = array_search($model::class, Post::LINK_TYPES, true);

        return $q->whereExists(fn ($e) => $e->from('news_item_links')->whereColumn('news_item_links.news_item_id', 'news_items.id')
            ->where('linkable_type', $type)->where('linkable_id', $model->getKey()));
    }

    /** Переход на оригинал — через счётчик. */
    public function goUrl(): string
    {
        return route('news.go', $this);
    }

    public function sourceName(): string
    {
        return $this->source?->name ?? (string) parse_url($this->url, PHP_URL_HOST);
    }
}
