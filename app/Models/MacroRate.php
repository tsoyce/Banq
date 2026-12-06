<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A310 · Значение показателя центробанка с даты (App\Services\Macro\MacroIndicators). */
class MacroRate extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['date' => 'date', 'value' => 'float', 'monthly' => 'boolean'];

    /** Дата без времени: в SQLite каст `date` писал бы «Y-m-d 00:00:00», и поиск по дате (уникальный ключ) промахивался. */
    public function setDateAttribute(mixed $value): void
    {
        $this->attributes['date'] = \Illuminate\Support\Carbon::parse($value)->toDateString();
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
