<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A348 · Третья партия декабря: вклады Bank RBK и кредитные карты One, Özen (database/data/kz/*-2026-12c.json).
 * В очередь проверки — кнопкой «Собрать» в админке → Данные → Источники данных; пишутся только после «Применить».
 */
return new class extends Migration
{
    private const SOURCES = [
        ['Вклады Казахстана · декабрь 2026, третья партия', 'kz/deposits-2026-12c.json'],
        ['Карты Казахстана · декабрь 2026, третья партия', 'kz/cards-2026-12c.json'],
    ];

    public function up(): void
    {
        $kz = DB::table('countries')->where('code', 'KZ')->value('id');
        if (! $kz) {
            return;
        }
        $now = now();
        foreach (self::SOURCES as [$name, $url]) {
            if (DB::table('harvest_sources')->where('kind', 'file')->where('url', $url)->exists()) {
                continue;
            }
            DB::table('harvest_sources')->insert([
                'country_id' => $kz, 'name' => $name, 'kind' => 'file', 'url' => $url, 'frequency' => 'manual',
                'is_active' => true, 'respect_robots' => true, 'terms_note' => 'Открытые условия с сайтов банков; ссылки на страницы — в пакете. Перед применением сверить.',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('harvest_sources')->where('kind', 'file')->whereIn('url', array_column(self::SOURCES, 1))->delete();
    }
};
