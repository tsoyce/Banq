<?php

namespace App\Services\Ratings;

use App\Models\Perk;
use App\Services\Reviews\ReviewTargets;
use Illuminate\Database\Eloquent\Model;

/**
 * A280 · Что можно оценивать в авторском рейтинге: всё, что есть в народном (ReviewTargets — банк, вклад, карта,
 * кредит, пакет, платёжная система), и плюшки (A285). Подписи, адреса и видимость берутся оттуда же.
 */
class AuthorSubjects
{
    public const PERK = ['class' => Perk::class, 'label' => 'Плюшки', 'one' => 'Плюшка', 'route' => 'perks.show', 'icon' => 'gift'];

    /** @return array<string, array{class: string, label: string, one: string, route: string, icon: string}> */
    public static function all(): array
    {
        return ReviewTargets::TYPES + ['perk' => self::PERK];
    }

    /** [тип => подпись] для выбора в админке. */
    public static function options(): array
    {
        return array_map(fn ($t) => $t['label'], self::all());
    }

    public static function meta(string $type): array
    {
        return self::all()[$type] ?? self::all()['bank'];
    }

    public static function typeOf(Model $m): ?string
    {
        return $m instanceof Perk ? 'perk' : ReviewTargets::typeOf($m);
    }

    public static function find(string $type, string $slug): ?Model
    {
        $class = self::all()[$type]['class'] ?? null;

        return $class ? $class::query()->where('slug', $slug)->first() : null;
    }

    public static function isVisible(Model $m): bool
    {
        return $m instanceof Perk ? (bool) $m->is_active : ReviewTargets::isVisible($m);
    }

    public static function name(?Model $m): string
    {
        return ReviewTargets::name($m);
    }

    public static function url(?Model $m): ?string
    {
        return $m instanceof Perk ? $m->url() : ReviewTargets::url($m);
    }

    /** Банк предмета (для подписи строки): у продукта — его банк, у банка, МПС и плюшки — нет. */
    public static function bankOf(Model $m): ?\App\Models\Bank
    {
        return in_array(self::typeOf($m), ['deposit', 'card', 'loan', 'package'], true) ? $m->bank : null;
    }
}
