<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A305 · Плюшка: программа бизнес-залов, страховка, fast track, консьерж. Где есть — PerkLink (карта, пакет, банк,
 * платёжная система, уровень карты) с условиями. Страница — /perks/{slug}, блок на страницах связанных сущностей —
 * perks._block (App\Services\Perks\PerkFinder).
 */
class Perk extends Model
{
    /** Вид → [подпись раздела, одна штука, иконка]. */
    public const KINDS = [
        'lounge' => ['Бизнес-залы', 'Бизнес-залы', 'plane'],
        'insurance' => ['Страховки', 'Страховка', 'shield'],
        'fast_track' => ['Fast Track', 'Fast Track', 'clock'],
        'concierge' => ['Консьерж', 'Консьерж', 'bell'],
        'other' => ['Другое', 'Плюшка', 'gift'],
    ];

    /** Где плюшка может быть: короткие типы morph map (те же, что у связей публикаций). */
    public const LINKABLE = ['card', 'package', 'card_tier', 'payment_system', 'bank'];

    protected $guarded = ['id'];

    protected $casts = ['highlights' => 'array', 'is_active' => 'boolean', 'sort' => 'integer'];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected static function booted(): void
    {
        static::saving(function (Perk $p) {
            $p->slug = $p->slug ?: (slug($p->name) ?: Str::random(8));
        });
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(PerkLink::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    /** Общие (без страны) и программы текущей страны витрины. */
    public function scopeForCountry(Builder $q, ?int $countryId = null): Builder
    {
        $id = $countryId ?? country()?->id;

        return $q->where(fn ($w) => $w->whereNull('country_id')->when($id, fn ($x) => $x->orWhere('country_id', $id)));
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('sort')->orderBy('name');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind][1] ?? $this->kind;
    }

    public function kindIcon(): string
    {
        return self::KINDS[$this->kind][2] ?? 'gift';
    }

    public function displayName(): string
    {
        return $this->name;
    }

    public function logoUrl(): ?string
    {
        if (! $this->logo) {
            return null;
        }

        return Str::startsWith($this->logo, ['http://', 'https://']) ? local_img($this->logo) : asset(ltrim($this->logo, '/'));
    }

    /** Две буквы для знака без логотипа. */
    public function initials(): string
    {
        $words = preg_split('/[\s\-]+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY);

        return mb_strtoupper(count($words) > 1 ? mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1) : mb_substr($this->name, 0, 2));
    }

    public function url(): string
    {
        return route('perks.show', $this);
    }
}
