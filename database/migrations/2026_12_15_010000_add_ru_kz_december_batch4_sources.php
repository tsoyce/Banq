<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A422 · Источники-пакеты 15.12: карты и подписки России, вклад ВТБ (ru/cards-2026-12.json);
 * вклады Forte и Eurasian, карты SMARTcard и Alğa (kz/data-2026-12d.json).
 * В очередь проверки — кнопкой «Собрать» в админке → Данные → Источники данных; пишутся только после «Применить».
 */
return new class extends Migration
{
    private const SOURCES = [
        ['RU', 'Карты и подписки России · декабрь 2026', 'ru/cards-2026-12.json'],
        ['KZ', 'Вклады и карты Казахстана · декабрь 2026, четвёртая партия', 'kz/data-2026-12d.json'],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::SOURCES as [$country, $name, $url]) {
            if (DB::table('harvest_sources')->where('kind', 'file')->where('url', $url)->exists()) {
                continue;
            }
            DB::table('harvest_sources')->insert([
                'country_id' => DB::table('countries')->where('code', $country)->value('id'), 'name' => $name, 'kind' => 'file', 'url' => $url,
                'frequency' => 'manual', 'is_active' => true, 'respect_robots' => true,
                'terms_note' => 'Открытые условия с сайтов банков; ссылки на страницы — в пакете. Перед применением сверить.',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('harvest_sources')->where('kind', 'file')->whereIn('url', array_column(self::SOURCES, 2))->delete();
    }
};
