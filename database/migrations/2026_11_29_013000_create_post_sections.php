<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A130 · Разделы журнала — первый уровень над рубриками: Новости, Обзоры, Аналитика, Гайды, Мнения, Технологии, Личное.
 * posts.section_id — раздел публикации; post_categories.section_id — раздел рубрики по умолчанию
 * (новая публикация рубрики попадает в него, если раздел не выбран).
 * Без внешних ключей: SQLite при удалении колонки с ключом пересобирает таблицу posts и каскадом стёр бы комментарии
 * и связи; удаление раздела обнуляет ссылки в PostSection::deleting.
 * A131 · Распределение существующих публикаций: список database/data/journal-sections.php → раздел рубрики → формат (kind).
 */
return new class extends Migration
{
    private const SECTIONS = [
        // slug, name, tagline, icon, color, kind
        ['news', 'Новости', 'Что происходит в банках: запуски, тарифы, изменения условий — коротко и по делу.', 'news', '#7b5cff', 'news'],
        ['reviews', 'Обзоры', 'Разборы банков, карт и пакетов услуг на личном опыте: что хорошо, что больно.', 'star', '#06b6d4', 'review'],
        ['analytics', 'Аналитика', 'Цифры, исследования и сравнения рынка: ставки, тарифы, цены.', 'chart', '#10b981', 'analytics'],
        ['guides', 'Гайды', 'Как выбрать, оформить и не переплатить: пошаговые инструкции и справочники.', 'bulb', '#f59e0b', 'guide'],
        ['opinion', 'Мнения', 'Колонка автора: личный взгляд на банки, сервис и клиентский опыт.', 'quote', '#ec4899', null],
        ['tech', 'Технологии', 'Финтех, интернет, связь и цифровые сервисы вокруг денег.', 'wifi', '#3b82f6', null],
        ['life', 'Личное', 'Блог вне банков: музыка, аниме, стихи, события и всё остальное.', 'heart', '#a855f7', null],
    ];

    /** Раздел рубрики по умолчанию (slug рубрики → раздел). */
    private const RUBRICS = [
        'news' => 'news', 'analytics' => 'analytics', 'reviews' => 'reviews', 'guides' => 'guides', 'opinion' => 'opinion',
        'banki' => 'reviews', 'ekonomika' => 'news', 'internet-i-tehnologii' => 'tech', 'informatsionnye-sistemy' => 'tech',
        'uchyoba' => 'tech', 'blog' => 'life', 'anime' => 'life', 'stihi' => 'life', 'c' => 'life',
    ];

    public function up(): void
    {
        Schema::create('post_sections', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60)->unique();
            $t->string('name', 80);
            $t->string('tagline', 255)->nullable();   // подзаголовок в шапке раздела
            $t->text('description')->nullable();       // SEO-описание / текст под шапкой
            $t->string('icon', 30)->nullable();
            $t->string('color', 7)->nullable();
            $t->string('kind', 20)->nullable();         // формат по умолчанию для новых публикаций раздела
            $t->boolean('market_news')->default(false); // показывать «Новости рынка» (A102) в разделе
            $t->boolean('in_nav')->default(true);       // подпункт «Журнала» в меню
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort')->default(500);
            $t->timestamps();
        });

        Schema::table('posts', function (Blueprint $t) {
            $t->unsignedBigInteger('section_id')->nullable()->after('category_id')->index();
        });
        Schema::table('post_categories', function (Blueprint $t) {
            $t->unsignedBigInteger('section_id')->nullable()->after('id')->index();
        });

        $now = now();
        foreach (self::SECTIONS as $i => [$slug, $name, $tagline, $icon, $color, $kind]) {
            DB::table('post_sections')->insert([
                'slug' => $slug, 'name' => $name, 'tagline' => $tagline, 'icon' => $icon, 'color' => $color, 'kind' => $kind,
                'market_news' => $slug === 'news', 'in_nav' => true, 'is_active' => true, 'sort' => ($i + 1) * 10,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $ids = DB::table('post_sections')->pluck('id', 'slug');

        foreach (self::RUBRICS as $rubric => $section) {
            DB::table('post_categories')->where('slug', $rubric)->update(['section_id' => $ids[$section]]);
        }

        // A131 · публикации: явный список → раздел рубрики → формат
        foreach ((array) require database_path('data/journal-sections.php') as $slug => $section) {
            DB::table('posts')->where('type', 'post')->where('slug', $slug)->update(['section_id' => $ids[$section] ?? null]);
        }
        $byRubric = DB::table('post_categories')->whereNotNull('section_id')->pluck('section_id', 'id');
        foreach ($byRubric as $category => $section) {
            DB::table('posts')->where('type', 'post')->whereNull('section_id')->where('category_id', $category)->update(['section_id' => $section]);
        }
        foreach (['news' => 'news', 'review' => 'reviews', 'analytics' => 'analytics', 'guide' => 'guides'] as $kind => $section) {
            DB::table('posts')->where('type', 'post')->whereNull('section_id')->where('kind', $kind)->update(['section_id' => $ids[$section]]);
        }
        rescue(fn () => Cache::forget('post_sections.all'), report: false);
    }

    public function down(): void
    {
        Schema::table('post_categories', function (Blueprint $t) {
            $t->dropIndex(['section_id']);
            $t->dropColumn('section_id');
        });
        Schema::table('posts', function (Blueprint $t) {
            $t->dropIndex(['section_id']);
            $t->dropColumn('section_id');
        });
        Schema::dropIfExists('post_sections');
        rescue(fn () => Cache::forget('post_sections.all'), report: false);
    }
};
