<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A105 · Стартовые источники новостей для Казахстана — ленты проверены 29.11.2026 (отвечают, RSS 2.0, свежие записи, robots.txt не запрещает).
 * Все — с модерацией (auto_publish = false); общим СМИ — фильтр по финансовым словам. Ставится один раз, если источников ещё нет.
 * + источник данных «Карты Казахстана · ноябрь 2026» (пакет database/data/kz/cards-2026-11.json, вручную) — в очередь проверки по кнопке «Собрать».
 */
return new class extends Migration
{
    private const FIN = 'банк, банков, депозит, вклад, ставк, кредит, ипотек, тенге, курс, нацбанк, нбрк, аррфр, инфляц, карт, kaspi, halyk, freedom, kase, финанс, платеж, платёж, visa, mastercard';

    public function up(): void
    {
        $kz = DB::table('countries')->where('code', 'KZ')->value('id');
        if (! $kz) {
            return;
        }
        $now = now();
        if (! DB::table('harvest_sources')->exists()) {
            DB::table('harvest_sources')->insert([
                'country_id' => $kz, 'name' => 'Карты Казахстана · ноябрь 2026', 'kind' => 'file', 'url' => 'kz/cards-2026-11.json', 'frequency' => 'manual',
                'is_active' => true, 'respect_robots' => true, 'terms_note' => 'Открытые условия с сайтов банков; ссылки на страницы — в пакете. Перед применением сверить.',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        if (DB::table('news_sources')->exists()) {
            return;
        }
        $rows = [
            ['LS — финансовый журнал', 'https://lsm.kz/rss', 'https://lsm.kz', 'media', null, 30],
            ['Kursiv Media Казахстан', 'https://kz.kursiv.media/feed/', 'https://kz.kursiv.media', 'media', self::FIN, 30],
            ['PROFIT.kz', 'https://profit.kz/rss/', 'https://profit.kz', 'media', self::FIN, 60],
            ['Tengrinews — главное', 'https://tengrinews.kz/news.rss', 'https://tengrinews.kz', 'media', self::FIN, 30],
        ];
        foreach ($rows as $i => [$name, $url, $site, $cat, $words, $interval]) {
            DB::table('news_sources')->insert([
                'country_id' => $kz, 'name' => $name, 'kind' => 'rss', 'category' => $cat, 'url' => $url, 'site_url' => $site, 'language' => 'ru',
                'include_words' => $words, 'is_active' => true, 'auto_publish' => false, 'respect_robots' => true, 'interval_minutes' => $interval, 'max_age_days' => 7,
                'terms_note' => 'На сайте — только заголовок, короткий анонс и активная ссылка на оригинал. Полный текст и фото не копируем.',
                'sort' => $i, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void {}
};
