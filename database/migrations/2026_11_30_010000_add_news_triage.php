<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A230 · Тема и спорность новостей рынка.
 *   news_sources.publish_mode — smart (бесспорное сразу, спорное на проверку) | auto (доверенный) | review (всё на проверку).
 *   news_items.topic_score, flags — очки темы и причины спорности (App\Services\News\NewsTriage); A233 theme — рубрика ленты.
 * Источники с «публиковать без проверки» → auto, остальные → smart. Уже собранное без решения модератора пересматривается.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_sources', function (Blueprint $t) {
            $t->string('publish_mode', 10)->default('smart')->after('auto_publish');
        });
        Schema::table('news_items', function (Blueprint $t) {
            $t->smallInteger('topic_score')->nullable()->after('status');
            $t->json('flags')->nullable()->after('topic_score');
            $t->string('theme', 16)->nullable()->after('flags')->index();
        });
        DB::table('news_sources')->where('auto_publish', true)->update(['publish_mode' => 'auto']);

        DB::table('news_items')->join('news_sources', 'news_sources.id', '=', 'news_items.news_source_id')
            ->select('news_items.id', 'news_items.title', 'news_items.summary', 'news_sources.category')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $r) {
                    DB::table('news_items')->where('id', $r->id)->update(['theme' => \App\Services\News\NewsTriage::themeOf($r->category, $r->title, $r->summary)]);
                }
            }, 'news_items.id', 'id');
        try {
            app(\App\Services\News\NewsTriage::class)->retriage();
        } catch (\Throwable $e) {
            report($e); // пересмотр можно повторить: php artisan banq:news-retriage
        }
    }

    public function down(): void
    {
        Schema::table('news_items', function (Blueprint $t) {
            $t->dropIndex(['theme']);
            $t->dropColumn(['topic_score', 'flags', 'theme']);
        });
        Schema::table('news_sources', fn (Blueprint $t) => $t->dropColumn('publish_mode'));
    }
};
