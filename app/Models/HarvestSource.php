<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A103 · Источник данных продуктов. Виды:
 *   bundle — по адресу лежит файл в формате обмена (JSON/CSV/XLSX/YAML/XML) — «как выгрузка Banq»;
 *   table  — HTML-таблица на странице банка: селектор таблицы + колонки → поля сущности обмена (+ постоянные поля);
 *   file   — пакет в репозитории (database/data/…): собранное вручную/Claude с адресами первоисточников.
 * Каждый сбор попадает в очередь «Сбор данных» (harvests) и применяется только после проверки человеком.
 */
class HarvestSource extends Model
{
    public const KINDS = ['bundle' => 'Файл обмена по адресу', 'table' => 'Таблица на странице', 'file' => 'Пакет в репозитории'];

    public const FREQUENCIES = ['manual' => 'Вручную', 'daily' => 'Каждый день', 'weekly' => 'Раз в неделю'];

    protected $guarded = ['id'];

    protected $casts = ['config' => 'array', 'is_active' => 'boolean', 'respect_robots' => 'boolean', 'last_run_at' => 'datetime'];

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function harvests(): HasMany
    {
        return $this->hasMany(Harvest::class);
    }

    public function isDue(): bool
    {
        // A360 · пакет из репозитория, который ещё ни разу не собирали, приходит с выкладкой — планировщик сам ставит его
        // в «Сбор данных» на проверку. Применяет по-прежнему человек; раньше пакет ждал ручного «Собрать», о котором не знали.
        if ($this->is_active && $this->kind === 'file' && ! $this->last_run_at) {
            return true;
        }
        $days = ['daily' => 1, 'weekly' => 7][$this->frequency] ?? null;

        return $this->is_active && $days && (! $this->last_run_at || $this->last_run_at->addDays($days)->subMinutes(30)->isPast());
    }
}
