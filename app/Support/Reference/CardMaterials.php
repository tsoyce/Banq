<?php

namespace App\Support\Reference;

/**
 * A246 · Материал физической карты. Справочник — подсказки в админке; можно вписать свой материал, он сохранится как есть.
 * tone — цвет отлива для нарисованной карты (металл); null — обычный пластик.
 */
class CardMaterials
{
    public const ALL = [
        'plastic' => ['label' => 'Пластик', 'tone' => null],
        'recycled' => ['label' => 'Переработанный пластик', 'tone' => null],
        'metal' => ['label' => 'Металл', 'tone' => '#9aa3ad'],
        'steel' => ['label' => 'Нержавеющая сталь', 'tone' => '#b8bec6'],
        'titanium' => ['label' => 'Титан', 'tone' => '#8c8f94'],
        'black_metal' => ['label' => 'Чёрный металл', 'tone' => '#2b2d31'],
        'brass' => ['label' => 'Латунь', 'tone' => '#c9a54b'],
        'gold' => ['label' => 'Золотое покрытие', 'tone' => '#d4af37'],
        'rose_gold' => ['label' => 'Розовое золото', 'tone' => '#d9a08b'],
        'silver' => ['label' => 'Серебро', 'tone' => '#c7cbd1'],
        'palladium' => ['label' => 'Палладий', 'tone' => '#a8adb3'],
        'platinum' => ['label' => 'Платина', 'tone' => '#d6d8db'],
        'wood' => ['label' => 'Дерево', 'tone' => null],
    ];

    /** Подпись: из справочника или как вписано. */
    public static function label(?string $v): ?string
    {
        return $v === null || $v === '' ? null : (self::ALL[$v]['label'] ?? $v);
    }

    /** Ключ по ключу или подписи («Титан» → titanium); свой материал — как есть. */
    public static function normalize(?string $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        foreach (self::ALL as $key => $m) {
            if (mb_strtolower($v) === $key || mb_strtolower($v) === mb_strtolower($m['label'])) {
                return $key;
            }
        }

        return $v;
    }

    /** Металлический отлив: из справочника; свой материал со словом «металл/сталь/титан…» — общий металл. */
    public static function tone(?string $v): ?string
    {
        if (! $v) {
            return null;
        }

        return array_key_exists($v, self::ALL) ? self::ALL[$v]['tone']
            : (preg_match('/метал|стал|титан|золот|серебр|платин|палладий|латун|metal|steel|titan|gold|silver/iu', $v) ? self::ALL['metal']['tone'] : null);
    }

    /** Подсказки для поля: ключ => подпись. */
    public static function options(): array
    {
        return array_map(fn ($m) => $m['label'], self::ALL);
    }
}
