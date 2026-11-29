<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A103 · Один сбор данных: пакет обмена + предпросмотр изменений. Ничего не пишет в каталог,
 * пока человек не нажмёт «Применить» (App\Services\Harvest\HarvestManager::apply).
 */
class Harvest extends Model
{
    public const STATUSES = ['pending' => 'Ждёт проверки', 'applied' => 'Применён', 'rejected' => 'Отклонён', 'failed' => 'Ошибка'];

    protected $guarded = ['id'];

    protected $casts = ['report' => 'array', 'source_urls' => 'array', 'reviewed_at' => 'datetime'];

    public function source(): BelongsTo
    {
        return $this->belongsTo(HarvestSource::class, 'harvest_source_id');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    public function scopePending(Builder $q): Builder
    {
        return $q->where('status', 'pending');
    }

    public function bundleArray(): array
    {
        return json_decode($this->bundle, true) ?: [];
    }

    /** Сколько строк изменится: создано + обновлено + удалено. */
    public function changes(): int
    {
        $s = $this->report['totals'] ?? [];

        return (int) (($s['created'] ?? 0) + ($s['updated'] ?? 0) + ($s['deleted'] ?? 0));
    }
}
