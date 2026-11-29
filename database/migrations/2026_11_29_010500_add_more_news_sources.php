<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A107 · Ещё источники новостей — ленты проверены 29.11.2026 (HTTP 200, RSS 2.0, свежие записи).
 *   Россия: ЦБ РФ (события, пресс-релизы — официальный регулятор, сразу на сайт), РБК, Ведомости «Банки», Коммерсантъ «Финансы».
 *   Казахстан: inbusiness.kz (с фильтром финансовых слов).
 * Не нашли рабочей ленты: Банки.ру (/xml/news.rss — заглушка HTML), Нацбанк РК, АРРФР, KASE, Forbes.kz, Zakon.kz — их сайты
 * не отвечают обходчикам; добавляются вручную в «Источники новостей» (тип «страница», селекторы), когда проверим с сервера.
 * Ставится по адресу: если такая лента уже есть — пропускаем. Нет России — заводим её выключенной (включить в «Странах»).
 */
return new class extends Migration
{
    private const FIN_RU = 'банк, вклад, депозит, ставк, кредит, ипотек, рубл, курс, цб, центробанк, банк россии, инфляц, карт, сбер, втб, т-банк, альфа, финанс, платеж, платёж, мир, сбп';

    private const FIN_KZ = 'банк, банков, депозит, вклад, ставк, кредит, ипотек, тенге, курс, нацбанк, нбрк, аррфр, инфляц, карт, kaspi, halyk, freedom, kase, финанс, платеж, платёж, visa, mastercard';

    private const TERMS = 'На сайте — только заголовок, короткий анонс и активная ссылка на оригинал. Полный текст и фото не копируем.';

    public function up(): void
    {
        $rows = [
            // страна, название, лента, сайт, категория, слова, интервал, сразу на сайт
            ['RU', 'Банк России — события', 'https://www.cbr.ru/rss/eventrss', 'https://www.cbr.ru', 'regulator', null, 60, true],
            ['RU', 'Банк России — пресс-релизы', 'https://www.cbr.ru/rss/RssPress', 'https://www.cbr.ru', 'regulator', null, 60, true],
            ['RU', 'РБК — новости', 'https://rssexport.rbc.ru/rbcnews/news/30/full.rss', 'https://www.rbc.ru', 'media', self::FIN_RU, 30, false],
            ['RU', 'Ведомости — банки', 'https://www.vedomosti.ru/rss/rubric/finance/banks', 'https://www.vedomosti.ru', 'media', null, 60, false],
            ['RU', 'Коммерсантъ — финансы', 'https://www.kommersant.ru/RSS/section-finance.xml', 'https://www.kommersant.ru', 'media', null, 60, false],
            ['KZ', 'inbusiness.kz', 'https://inbusiness.kz/ru/rss', 'https://inbusiness.kz', 'media', self::FIN_KZ, 30, false],
        ];
        $now = now();
        if (! DB::table('countries')->where('code', 'RU')->exists() && ! DB::table('countries')->where('slug', 'ru')->exists()) {
            DB::table('countries')->insert([
                'code' => 'RU', 'slug' => 'ru', 'name' => 'Россия', 'name_genitive' => 'России', 'name_locative' => 'в России', 'name_en' => 'Russia',
                'flag' => '🇷🇺', 'currency' => 'RUB', 'currency_symbol' => '₽', 'currencies' => json_encode(['RUB', 'USD', 'EUR', 'CNY']),
                'locale' => 'ru', 'timezone' => 'Europe/Moscow', 'phone_code' => '+7', 'is_active' => false, 'sort' => 20, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $sort = (int) DB::table('news_sources')->max('sort');
        foreach ($rows as [$code, $name, $url, $site, $cat, $words, $interval, $auto]) {
            $country = DB::table('countries')->where('code', $code)->value('id');
            if (! $country || DB::table('news_sources')->where('url', $url)->exists()) {
                continue;
            }
            DB::table('news_sources')->insert([
                'country_id' => $country, 'name' => $name, 'kind' => 'rss', 'category' => $cat, 'url' => $url, 'site_url' => $site, 'language' => 'ru',
                'include_words' => $words, 'is_active' => true, 'auto_publish' => $auto, 'respect_robots' => true, 'interval_minutes' => $interval, 'max_age_days' => 7,
                'terms_note' => self::TERMS, 'sort' => ++$sort, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void {}
};
