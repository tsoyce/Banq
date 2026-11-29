<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A100 · Новости рынка из внешних источников (RSS/Atom/JSON Feed/HTML-страница новостей).
 *
 *   news_sources — откуда берём: адрес ленты, страна, банк (пресс-центр банка), как часто, модерация, фильтры слов.
 *   news_items   — что собрали: заголовок, короткий анонс (не полный текст — уважаем правила сайтов), ссылка на оригинал,
 *                  статус модерации, связи с банками и платёжными системами (news_item_links, morph map как у публикаций).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_sources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('country_id')->nullable()->constrained()->nullOnDelete(); // пусто — международный
            $t->foreignId('bank_id')->nullable()->constrained()->nullOnDelete();    // официальный пресс-центр банка
            $t->string('name', 160);
            $t->string('kind', 16)->default('rss');      // rss (RSS/Atom/RDF/JSON Feed) | html (страница со списком новостей)
            $t->string('category', 16)->default('media'); // regulator | bank | media | exchange
            $t->string('url', 1000);                      // адрес ленты или страницы
            $t->string('site_url', 500)->nullable();      // главная сайта — подпись «источник»
            $t->string('language', 8)->nullable();
            $t->json('config')->nullable();               // html: селекторы item/title/link/date/summary/image
            $t->text('include_words')->nullable();        // через запятую или с новой строки; пусто — все
            $t->text('exclude_words')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('auto_publish')->default(false);  // доверенный источник — сразу на сайт, иначе — на модерацию
            $t->boolean('respect_robots')->default(true);
            $t->unsignedInteger('interval_minutes')->default(60);
            $t->unsignedSmallInteger('max_age_days')->default(14);
            $t->text('terms_note')->nullable();           // условия использования материалов сайта
            $t->string('etag', 255)->nullable();
            $t->string('last_modified', 64)->nullable();
            $t->timestamp('last_fetched_at')->nullable();
            $t->string('last_status', 16)->nullable();    // ok | not_modified | error | blocked
            $t->string('last_error', 500)->nullable();
            $t->unsignedInteger('last_new')->default(0);
            $t->unsignedSmallInteger('fails')->default(0);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
            $t->index(['is_active', 'last_fetched_at']);
        });

        Schema::create('news_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('news_source_id')->constrained()->cascadeOnDelete();
            $t->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $t->string('guid_hash', 64);              // sha256 guid/ссылки — уникален в источнике
            $t->string('title_hash', 64)->index();    // для склейки одной новости из разных источников
            $t->string('url', 1000);
            $t->string('title', 300);
            $t->text('summary')->nullable();          // до ~400 символов, без HTML
            $t->string('image_url', 1000)->nullable();
            $t->string('author', 160)->nullable();
            $t->timestamp('published_at')->nullable()->index();
            $t->string('status', 16)->default('pending'); // pending | published | rejected
            $t->boolean('is_pinned')->default(false);
            $t->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('moderated_at')->nullable();
            $t->foreignId('post_id')->nullable()->constrained()->nullOnDelete(); // переписано в журнал
            $t->unsignedInteger('clicks')->default(0);
            $t->timestamps();
            $t->unique(['news_source_id', 'guid_hash']);
            $t->index(['status', 'published_at']);
        });

        Schema::create('news_item_links', function (Blueprint $t) {
            $t->foreignId('news_item_id')->constrained()->cascadeOnDelete();
            $t->string('linkable_type', 20);
            $t->unsignedBigInteger('linkable_id');
            $t->boolean('is_auto')->default(true); // найдено по названию; false — поставил модератор
            $t->primary(['news_item_id', 'linkable_type', 'linkable_id']);
            $t->index(['linkable_type', 'linkable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_item_links');
        Schema::dropIfExists('news_items');
        Schema::dropIfExists('news_sources');
    }
};
