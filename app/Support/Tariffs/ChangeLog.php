<?php

namespace App\Support\Tariffs;

use App\Models\DataChange;

/**
 * A331 · Журнал правок тарифов: одно поле — одна строка в data_changes. Один вход для всех путей записи:
 * движок обмена (таблица, файл, API, консоль — DataExchange::runRow) и форма записи (ResourceController::update).
 */
final class ChangeLog
{
    /** Длинные поля (описание, условия JSON) не храним: их история — не тарифы. */
    private const SKIP = ['description', 'conditions', 'image', 'color', 'color_2', 'sort', 'updated_at', 'created_at'];

    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes  поле → [было, стало]
     */
    public static function record(string $entity, ?int $recordId, array $changes, string $source, ?int $userId = null, ?int $importId = null): void
    {
        if (! $recordId || ! $changes || ! in_array($entity, TariffSheets::entities(), true)) {
            return;
        }
        $now = now();
        $rows = [];
        foreach ($changes as $field => [$old, $new]) {
            if (in_array($field, self::SKIP, true) || str_ends_with($field, '_id')) {
                continue;
            }
            $rows[] = [
                'entity' => $entity, 'record_id' => $recordId, 'field' => $field,
                'old_value' => json_encode($old, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
                'new_value' => json_encode($new, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
                'source' => $source, 'user_id' => $userId, 'import_id' => $importId, 'created_at' => $now,
            ];
        }
        if ($rows) {
            DataChange::query()->insert($rows);
        }
    }

    /** Откуда пришла правка в движок обмена. */
    public static function sourceOf(string $source, ?string $format): string
    {
        return match (true) {
            $format === 'grid' => 'grid',
            in_array($source, ['api', 'cli'], true) => $source,
            default => 'file',
        };
    }

    public const SOURCES = ['grid' => 'таблица', 'file' => 'файл', 'api' => 'API', 'cli' => 'консоль', 'form' => 'карточка'];
}
