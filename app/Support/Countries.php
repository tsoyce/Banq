<?php

namespace App\Support;

use App\Support\Reference\CountryCatalog;

/**
 * A28 · Страны для профиля пользователя (ISO 3166-1 alpha-2).
 * Справочник стран портала (банки, валюты, регуляторы) — отдельный модуль; здесь только подписи для анкеты.
 */
final class Countries
{
    public const LIST = [
        'KZ' => 'Казахстан', 'UZ' => 'Узбекистан', 'KG' => 'Кыргызстан', 'TJ' => 'Таджикистан', 'TM' => 'Туркменистан',
        'RU' => 'Россия', 'BY' => 'Беларусь', 'AM' => 'Армения', 'AZ' => 'Азербайджан', 'GE' => 'Грузия',
        'UA' => 'Украина', 'MD' => 'Молдова', 'MN' => 'Монголия', 'TR' => 'Турция', 'AE' => 'ОАЭ',
        'CN' => 'Китай', 'KR' => 'Корея', 'DE' => 'Германия', 'GB' => 'Великобритания', 'US' => 'США',
    ];

    public static function name(?string $code): ?string
    {
        if (! $code) {
            return null;
        }
        $code = strtoupper($code);

        return self::LIST[$code] ?? CountryCatalog::find($code)['name'] ?? $code;
    }

    /**
     * A212 · Все страны анкеты: короткий список + справочник стран (A180), по алфавиту.
     *
     * @return array<string, string> код → название
     */
    public static function all(): array
    {
        static $all;

        return $all ??= collect(CountryCatalog::all())->map(fn ($c) => $c['name'])->merge(self::LIST)
            ->sort(fn ($a, $b) => strcoll($a, $b))->all();
    }

    /** A212 · Телефонный код страны (+7, +998…) — подсказка в поле телефона. */
    public static function phoneCode(?string $code): ?string
    {
        return CountryCatalog::find($code)['phone_code'] ?? null;
    }
}
