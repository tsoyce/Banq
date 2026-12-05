<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A280 · Оценка предмета в авторском рейтинге: баллы по критериям, итог, вывод, плюсы и минусы. */
class AuthorRatingEntry extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['scores' => 'array', 'pros' => 'array', 'cons' => 'array', 'total' => 'float'];

    /** Место в рейтинге — выставляет AuthorRating::ranked(). */
    public ?int $place = null;

    public function rating(): BelongsTo
    {
        return $this->belongsTo(AuthorRating::class, 'author_rating_id');
    }

    public function rateable(): MorphTo
    {
        return $this->morphTo();
    }

    /** Балл критерия или null. */
    public function scoreOf(string $key): ?float
    {
        $v = ($this->scores ?? [])[$key] ?? null;

        return is_numeric($v) ? (float) $v : null;
    }
}
