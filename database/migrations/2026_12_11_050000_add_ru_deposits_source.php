<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;

/**
 * A391 · Источник-пакет «Вклады России · декабрь 2026» (database/data/ru/deposits-2026-12.json).
 * Страна RU создаётся самим пакетом при «Применить», поэтому источник без страны, если её ещё нет.
 */
return new class extends Migration
{
    private const URL = 'ru/deposits-2026-12.json';

    public function up(): void
    {
        if (DB::table('harvest_sources')->where('kind', 'file')->where('url', self::URL)->exists()) {
            return;
        }
        $now = now();
        DB::table('harvest_sources')->insert([
            'country_id' => DB::table('countries')->where('code', 'RU')->value('id'), 'name' => 'Вклады России · декабрь 2026', 'kind' => 'file',
            'url' => self::URL, 'frequency' => 'manual', 'is_active' => true, 'respect_robots' => true,
            'terms_note' => 'Открытые условия с сайтов банков; ссылки на страницы — в пакете. Перед применением сверить.',
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('harvest_sources')->where('kind', 'file')->where('url', self::URL)->delete();
    }
};
