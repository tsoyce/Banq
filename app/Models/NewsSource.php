<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A100 · Источник новостей рынка: лента RSS/Atom/JSON Feed или HTML-страница со списком новостей (селекторы в config).
 * Собирает App\Services\News\NewsCollector по расписанию (banq:news-fetch) — не чаще interval_minutes,
 * после ошибок — реже (экспоненциальная пауза до ×16). Сайт запретил в robots.txt — не ходим.
 */
class NewsSource extends Model
{
    public const KINDS = ['rss' => 'Лента RSS / Atom / JSON Feed', 'html' => 'Страница новостей (HTML, селекторы)'];

    public const CATEGORIES = ['regulator' => 'Регулятор, нацбанк', 'bank' => 'Банк', 'media' => 'СМИ', 'exchange' => 'Биржа', 'other' => 'Другое'];

    protected $guarded = ['id'];

    protected $casts = [
        'config' => 'array', 'is_active' => 'boolean', 'auto_publish' => 'boolean', 'respect_robots' => 'boolean',
        'interval_minutes' => 'integer', 'max_age_days' => 'integer', 'last_fetched_at' => 'datetime', 'fails' => 'integer', 'last_new' => 'integer',
    ];

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(NewsItem::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    /** Пора ли собирать: интервал источника, после ошибок — ×2, ×4 … ×16. */
    public function isDue(): bool
    {
        if (! $this->last_fetched_at) {
            return true;
        }
        $minutes = max(5, $this->interval_minutes) * (2 ** min(4, $this->fails));

        return $this->last_fetched_at->addMinutes($minutes)->isPast();
    }

    /** Слова фильтра списком (запятая, точка с запятой или новая строка). */
    public static function words(?string $text): array
    {
        return array_values(array_filter(array_map(fn ($w) => mb_strtolower(trim($w)), preg_split('/[,;\n]+/u', (string) $text))));
    }

    public function host(): string
    {
        return (string) parse_url($this->site_url ?: $this->url, PHP_URL_HOST);
    }

    public function label(): string
    {
        return $this->name;
    }
}
