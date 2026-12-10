<?php

namespace App\Support\Tariffs;

use App\Admin\Resource;
use App\Models\DataChange;
use Illuminate\Database\Eloquent\Model;

/**
 * A334 · Последние правки одной записи для карточки в админке (справа, «Правки»).
 * Источник тот же, что у истории в таблице тарифов: data_changes (ChangeLog::record).
 */
final class RecordChanges
{
    public const LIMIT = 8;

    /** @return list<array{label: string, old: string, new: string, ago: ?string, who: ?string, source: string}> */
    public static function for(Resource $resource, Model $model): array
    {
        $entity = $resource->exchangeEntity();
        if (! $entity || ! in_array($entity, TariffSheets::entities(), true)) {
            return [];
        }
        $labels = collect($resource->fields($model))->pluck('label', 'name')->all();

        return DataChange::query()->with('user:id,name')
            ->where('entity', $entity)->where('record_id', $model->getKey())
            ->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (DataChange $c) => [
                'label' => $labels[$c->field] ?? $c->field,
                'old' => self::show($c->old_value), 'new' => self::show($c->new_value),
                'ago' => $c->created_at?->diffForHumans(), 'who' => $c->user?->name,
                'source' => ChangeLog::SOURCES[$c->source] ?? $c->source,
            ])->all();
    }

    private static function show(mixed $v): string
    {
        return match (true) {
            $v === null, $v === '', $v === [] => '—',
            is_bool($v) => $v ? 'да' : 'нет',
            is_array($v) => implode(', ', array_map(fn ($x) => is_scalar($x) ? (string) $x : json_encode($x, JSON_UNESCAPED_UNICODE), $v)),
            is_numeric($v) => str_replace(',', ' ', rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.')),
            default => (string) $v,
        };
    }
}
