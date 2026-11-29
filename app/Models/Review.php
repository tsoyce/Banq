<?php

namespace App\Models;

use App\Services\Reviews\ReviewTargets;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A18 · Отзыв. Виден на сайте и входит в народный рейтинг только после одобрения модератором.
 * A90 · Предмет отзыва — любая сущность из ReviewTargets (reviewable: bank, deposit, card, package, payment_system).
 * bank_id — банк предмета (рейтинг банка собирает отзывы о нём и его продуктах), country_id — страна отзыва.
 * Оба заполняются сами при сохранении; старый вызов с одним bank_id создаёт отзыв о банке.
 */
class Review extends Model
{
    public const STATUSES = ['pending' => 'на модерации', 'approved' => 'опубликован', 'rejected' => 'отклонён'];

    /** A90 · Причины жалобы читателя. */
    public const REPORT_REASONS = ['spam' => 'Реклама или спам', 'offensive' => 'Оскорбления', 'fake' => 'Похоже на накрутку', 'personal' => 'Личные данные', 'other' => 'Другое'];

    /** A90 · Готовые причины отказа для модератора. */
    public const REJECT_REASONS = [
        'Отзыв не о предмете — расскажите о своём опыте с ним',
        'Реклама, ссылки или контакты',
        'Оскорбления или нецензурная лексика',
        'Личные данные: номера карт, телефоны, ФИО сотрудников',
        'Слишком коротко — добавьте подробностей',
        'Повтор уже опубликованного отзыва',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'score' => 'integer',
        'helpful' => 'integer',
        'reports' => 'integer',
        'criteria' => 'array',
        'flags' => 'array',
        'recommend' => 'boolean',
        'edited_by_moderator' => 'boolean',
        'moderated_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (Review $r) {
            if (! $r->reviewable_type && $r->bank_id) {
                $r->reviewable_type = 'bank';
                $r->reviewable_id = $r->bank_id;
            }
            if ($r->isDirty(['reviewable_type', 'reviewable_id']) && ($target = $r->reviewable()->first())) {
                $r->bank_id = ReviewTargets::bankId($target);
                $r->country_id ??= ReviewTargets::countryId($target);
            }
        });
    }

    public function reviewable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function voters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'review_votes')->withPivot('created_at');
    }

    public function reporters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'review_reports')->withPivot(['reason', 'note', 'created_at']);
    }

    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('status', 'approved');
    }

    public function scopePending(Builder $q): Builder
    {
        return $q->where('status', 'pending');
    }

    /** Отзывы о предмете (модели). */
    public function scopeAbout(Builder $q, Model $target): Builder
    {
        return $q->where('reviewable_type', ReviewTargets::typeOf($target))->where('reviewable_id', $target->getKey());
    }

    /** Отзывы страны: id, модель или null — текущая страна витрины (без страны — все). */
    public function scopeInCountry(Builder $q, Country|int|null $country = null): Builder
    {
        $id = $country instanceof Country ? $country->id : ($country ?? app(\App\Support\CurrentCountry::class)->id());

        return $id ? $q->where($q->qualifyColumn('country_id'), $id) : $q;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    // ── Предмет отзыва ─────────────────────────────────────

    public function typeLabel(): string
    {
        return ReviewTargets::TYPES[$this->reviewable_type]['one'] ?? '';
    }

    public function targetName(): string
    {
        return ReviewTargets::name($this->reviewable);
    }

    public function targetUrl(): ?string
    {
        return ReviewTargets::url($this->reviewable);
    }

    /** Подпись «Карта Kaspi Gold · Kaspi Bank» — с банком, если предмет не сам банк. */
    public function targetTitle(): string
    {
        $name = $this->targetName();
        if ($this->reviewable_type !== 'bank' && $this->bank && ! str_contains($name, $this->bank->displayName())) {
            $name .= ' · '.$this->bank->displayName();
        }

        return $name;
    }

    /** Оценки по критериям с подписями вида: [подпись => 1–5]. */
    public function criteriaScores(): array
    {
        $labels = ReviewTargets::criteria((string) $this->reviewable_type);
        $out = [];
        foreach ((array) $this->criteria as $k => $v) {
            if (isset($labels[$k]) && $v) {
                $out[$labels[$k]] = (int) $v;
            }
        }

        return $out;
    }

    public function usageLabel(): ?string
    {
        return ReviewTargets::USAGE[$this->usage] ?? null;
    }

    /** Подписи меток модерации (ReviewFlags). */
    public function flagLabels(): array
    {
        return array_values(array_intersect_key(\App\Services\Reviews\ReviewFlags::LABELS, array_flip((array) $this->flags)));
    }
}
