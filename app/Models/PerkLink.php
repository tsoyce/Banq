<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A285 · Где есть плюшка и на каких условиях: карта, пакет, уровень карты, платёжная система или банк. */
class PerkLink extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['visits' => 'integer', 'is_unlimited' => 'boolean'];

    public function perk(): BelongsTo
    {
        return $this->belongsTo(Perk::class);
    }

    public function linkable(): MorphTo
    {
        return $this->morphTo();
    }

    /** Условия одной строкой: «безлимит», «4 прохода в год · для держателя и гостя». */
    public function termsLabel(): ?string
    {
        $parts = [];
        if ($this->is_unlimited) {
            $parts[] = 'безлимит';
        } elseif ($this->visits) {
            $parts[] = $this->visits.' '.plural($this->visits, 'проход', 'прохода', 'проходов').' в год';
        }
        if ($this->terms) {
            $parts[] = $this->terms;
        }

        return $parts ? implode(' · ', $parts) : null;
    }
}
