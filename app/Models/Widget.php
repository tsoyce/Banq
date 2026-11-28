<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A60 · Виджет витрины: зона (area), вид (type), заголовок, настройки, порядок, страна (null — все). */
class Widget extends Model
{
    protected $fillable = ['area', 'type', 'title', 'settings', 'sort', 'is_active', 'country_id'];

    protected $casts = ['settings' => 'array', 'is_active' => 'boolean', 'sort' => 'integer'];

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
