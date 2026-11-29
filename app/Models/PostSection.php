<?php

namespace App\Models;

use App\Support\Installation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * A130 · Раздел журнала — первый уровень: Новости, Обзоры, Аналитика, Гайды, Мнения, Технологии, Личное.
 * Под разделом — рубрики (второй уровень, post_categories) и теги. Адрес — /blog/{slug}
 * (slug раздела не может совпадать с адресом публикации — проверка в админке).
 */
class PostSection extends Model
{
    private const CACHE = 'post_sections.all';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'in_nav' => 'boolean', 'market_news' => 'boolean', 'sort' => 'integer'];

    protected static function booted(): void
    {
        static::saved(fn () => static::flush());
        static::deleting(function (PostSection $s) { // ссылки без внешнего ключа — обнуляем сами
            Post::withoutGlobalScopes()->where('section_id', $s->id)->update(['section_id' => null]);
            PostCategory::query()->where('section_id', $s->id)->update(['section_id' => null]);
        });
        static::deleted(fn () => static::flush());
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'section_id');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(PostCategory::class, 'section_id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('sort')->orderBy('name');
    }

    public function url(): string
    {
        return route('blog.show', $this->slug);
    }

    public function colorOrDefault(): string
    {
        return $this->color ?: '#7b5cff';
    }

    /**
     * Включённые разделы по порядку — для меню, виджетов и ленты (кеш до сохранения раздела).
     * До миграции или установки — пустой список.
     */
    public static function cached(): Collection
    {
        try {
            if (! Installation::isInstalled()) {
                return new Collection;
            }

            if (($hit = Cache::get(self::CACHE)) instanceof Collection) {
                return $hit;
            }
            if (! Schema::hasTable('post_sections')) {
                return new Collection; // до миграции — не кешируем пустоту
            }
            $all = static::query()->active()->ordered()->get();
            Cache::forever(self::CACHE, $all);

            return $all;
        } catch (Throwable) {
            return new Collection;
        }
    }

    public static function findCached(?string $slug): ?self
    {
        return $slug ? static::cached()->firstWhere('slug', $slug) : null;
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE);
    }
}
