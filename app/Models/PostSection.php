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
    private const CACHE = 'post_sections.v2';

    /** A275 · Разделы, уже собранные в этом запросе, лежат в контейнере приложения (сбрасывается flush). */
    private const MEMO = 'post_sections.memo';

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
        // A275 · Раньше в кеш клалась коллекция моделей, а кеш Laravel 13 объекты не восстанавливает
        // (cache.serializable_classes = false): каждый вызов промахивался и шёл в базу — 46 раз за показ главной
        // (запрос разделов + проверка таблицы в information_schema). Теперь в кеше — простые массивы атрибутов,
        // а модели собираются один раз за запрос (self::MEMO).
        if (app()->bound(self::MEMO)) {
            return app(self::MEMO);
        }
        try {
            if (! Installation::isInstalled()) {
                return new Collection;
            }

            $rows = Cache::get(self::CACHE);
            if (! is_array($rows)) {
                if (! Schema::hasTable('post_sections')) {
                    return new Collection; // до миграции — не кешируем пустоту
                }
                $rows = static::query()->active()->ordered()->get()->map->getAttributes()->all();
                Cache::forever(self::CACHE, $rows);
            }

            $all = static::hydrate($rows);
            app()->instance(self::MEMO, $all);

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
        app()->forgetInstance(self::MEMO);
        Cache::forget(self::CACHE);
    }
}
