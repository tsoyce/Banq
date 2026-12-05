<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\NewsItem;
use App\Models\NewsSource;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\PostSection;
use App\Services\Exchange\DataExchange;
use App\Services\Exchange\EntityRegistry;
use App\Services\Exchange\ImportOptions;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A130–A136 · Разделы журнала: модель и распределение, страница раздела, меню, виджеты, админка, обмен данными. */
class JournalSectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    private function makePost(string $slug, array $attrs = []): Post
    {
        return Post::create($attrs + ['title' => 'Материал '.$slug, 'slug' => $slug, 'status' => 'published', 'published_at' => now()->subHour(), 'kind' => 'article', 'type' => 'post']);
    }

    private function section(string $slug): PostSection
    {
        return PostSection::query()->where('slug', $slug)->firstOrFail();
    }

    /** A275 · Разделы берутся из кеша, а не из базы: кеш с сериализацией (как файловый на сервере) объекты не восстанавливает. */
    public function test_sections_come_from_serialized_cache_without_queries(): void
    {
        config(['cache.default' => 'file', 'cache.stores.file.path' => storage_path('framework/testing/cache-a275')]);
        PostSection::flush();
        $this->assertNotEmpty(PostSection::cached()); // прогрев: запрос в базу и запись в кеш

        app()->forgetInstance('post_sections.memo'); // следующий запрос к сайту
        DB::flushQueryLog();
        DB::enableQueryLog();
        $all = PostSection::cached();
        PostSection::cached();
        PostSection::findCached($all->first()->slug);
        $this->assertSame([], DB::getQueryLog());
        $this->assertInstanceOf(PostSection::class, $all->first());
        $this->assertTrue($all->first()->is_active);

        $all->first()->update(['name' => 'Переименован']); // сохранение сбрасывает кеш
        $this->assertSame('Переименован', PostSection::cached()->firstWhere('id', $all->first()->id)->name);
        Cache::store('file')->flush();
    }
    public function test_migration_seeds_sections_and_links_rubrics(): void
    {
        $this->assertSame(['news', 'reviews', 'analytics', 'guides', 'opinion', 'tech', 'life'], PostSection::query()->ordered()->pluck('slug')->all());
        $this->assertTrue($this->section('news')->market_news);
        $this->assertSame('analytics', PostCategory::query()->where('slug', 'analytics')->first()->section->slug);

        // список перенесённых публикаций ссылается только на существующие разделы
        $map = require database_path('data/journal-sections.php');
        $this->assertGreaterThanOrEqual(84, count($map));
        $this->assertEmpty(array_diff(array_unique($map), PostSection::query()->pluck('slug')->all()));
    }

    public function test_migration_distributes_existing_posts(): void
    {
        $banki = PostCategory::create(['name' => 'Банки', 'slug' => 'banki']);
        $anime = PostCategory::create(['name' => 'Anime', 'slug' => 'anime']);
        $listed = $this->makePost('byekaspi2020', ['category_id' => $banki->id]);      // в списке → Мнения
        $byRubric = $this->makePost('new-halyk-card', ['category_id' => $banki->id]); // нет в списке → раздел рубрики (Обзоры)
        $offtopic = $this->makePost('some-anime', ['category_id' => $anime->id]);    // рубрика Anime → Личное
        $byKind = $this->makePost('kak-vybrat', ['kind' => 'guide']);                // без рубрики → по формату

        $m = require database_path('migrations/2026_11_29_013000_create_post_sections.php');
        $m->down();
        PostSection::flush();
        $m->up();

        $sec = fn (Post $p) => PostSection::find(Post::withoutGlobalScopes()->find($p->id)->section_id)?->slug;
        $this->assertSame('opinion', $sec($listed));
        $this->assertSame('reviews', $sec($byRubric));
        $this->assertSame('life', $sec($offtopic));
        $this->assertSame('guides', $sec($byKind));
    }

    public function test_new_post_takes_section_of_its_rubric_unless_chosen(): void
    {
        $cat = PostCategory::query()->where('slug', 'guides')->first();
        $this->assertSame($this->section('guides')->id, $this->makePost('a', ['category_id' => $cat->id])->section_id);
        $this->assertSame($this->section('opinion')->id, $this->makePost('b', ['category_id' => $cat->id, 'section_id' => $this->section('opinion')->id])->section_id);
    }

    public function test_section_page_lists_only_its_posts_without_rubric_navigation(): void
    {
        $reviews = $this->section('reviews');
        $banki = PostCategory::create(['name' => 'Банки', 'slug' => 'banki', 'section_id' => $reviews->id]);
        $tech = PostCategory::create(['name' => 'Гаджеты', 'slug' => 'gadgets']);
        $this->makePost('review-one', ['title' => 'Обзор Halyk Persona', 'category_id' => $banki->id]);
        $this->makePost('review-two', ['title' => 'Обзор Apple Pay', 'category_id' => $tech->id, 'section_id' => $reviews->id]);
        $this->makePost('opinion-one', ['title' => 'Колонка про сервис', 'section_id' => $this->section('opinion')->id]);

        $this->get('/blog/reviews')->assertOk()
            ->assertSee('Обзоры')
            ->assertSee('Обзор Halyk Persona')->assertSee('Обзор Apple Pay')->assertDontSee('Колонка про сервис')
            ->assertDontSee('/blog/reviews?c=banki', false)->assertDontSee('Все рубрики')->assertSee('class="jtab is-active"', false); // A177 · рубрики не выводятся

        // старый адрес рубрики внутри раздела продолжает работать
        $this->get('/blog/reviews?c=gadgets')->assertOk()->assertSee('Обзор Apple Pay')->assertSee('Обзоры · Гаджеты');

        // общая лента — вкладки разделов с числами, публикация — крошки «Журнал / Обзоры» (A177 · без рубрики)
        $this->get('/blog')->assertOk()->assertSee('Разделы журнала')->assertSee('href="'.url('/blog/opinion').'"', false);
        $this->get('/blog/review-one')->assertOk()->assertSee('Обзор Halyk Persona')->assertSee('href="'.url('/blog/reviews').'"', false)->assertDontSee('/blog/reviews?c=banki', false);

        // скрытый раздел — 404 (если нет публикации с таким адресом)
        $reviews->update(['is_active' => false]);
        $this->get('/blog/reviews')->assertNotFound();
    }

    /** A177 · Шапка ленты: «Свежее» с последними заголовками, темы под поиском, без блоков «Рубрики»/«Темы» в колонке. */
    public function test_feed_header_has_fresh_headlines_and_tags_without_rubric_lists(): void
    {
        $this->makePost('featured-one', ['title' => 'Главный материал', 'is_featured' => true, 'section_id' => $this->section('news')->id]);
        $post = $this->makePost('fresh-one', ['title' => 'Свежая новость про ставки', 'section_id' => $this->section('news')->id]);
        $post->tags()->attach(\App\Models\Tag::create(['name' => 'ставки', 'slug' => 'stavki'])->id);

        $this->get('/blog')->assertOk()
            ->assertSee('jpulse', false)->assertSee('Свежая новость про ставки') // главный материал в «Свежее» не повторяется->assertSee('#ставки')
            ->assertDontSee('>Рубрики</h2>', false)->assertDontSee('>Темы</h2>', false)->assertDontSee('без воды');
    }

    /** A178 · Колонка журнала — зона виджетов blog_aside: по умолчанию самое читаемое и рейтинг; в разделе — самое читаемое раздела. */
    public function test_journal_aside_is_widget_zone(): void
    {
        $this->makePost('read-one', ['title' => 'Очень читаемый материал', 'views' => 500, 'section_id' => $this->section('reviews')->id]);
        $this->makePost('read-two', ['title' => 'Второй материал', 'section_id' => $this->section('reviews')->id]);

        $this->get('/blog')->assertOk()->assertSee('Самое читаемое')->assertSee('Рейтинг банков');
        $this->get('/blog/reviews')->assertOk()->assertSee('Самое читаемое в разделе')->assertDontSee('trend-list', false);
        $this->assertArrayHasKey('blog_aside', app(\App\Widgets\WidgetRegistry::class)->areas());
    }

    public function test_news_section_shows_market_news(): void
    {
        $this->makePost('news-one', ['section_id' => $this->section('news')->id]);
        Http::fake();
        $kz = Country::query()->where('code', 'KZ')->first();
        $source = NewsSource::create(['name' => 'Нацбанк', 'url' => 'https://n.example.kz/rss', 'country_id' => $kz?->id, 'kind' => 'rss', 'category' => 'regulator']);
        NewsItem::create(['news_source_id' => $source->id, 'country_id' => $kz?->id, 'guid_hash' => 'g1', 'title_hash' => 't1', 'url' => 'https://n.example.kz/1',
            'title' => 'Нацбанк сохранил базовую ставку', 'published_at' => now()->subHour(), 'status' => 'published']);

        $this->get('/blog/news')->assertOk()->assertSee('Новости рынка')->assertSee('Нацбанк сохранил базовую ставку');
        $this->get('/blog/reviews')->assertOk()->assertDontSee('Нацбанк сохранил базовую ставку');
    }

    public function test_menu_has_journal_subsections_and_section_keys(): void
    {
        $this->makePost('n1', ['section_id' => $this->section('news')->id]);
        $item = Navigation::item('news');
        $this->assertCount(7, $item['children']);
        $this->assertSame(url('/blog/reviews'), collect($item['children'])->firstWhere('key', 'journal:reviews')['href']);
        $this->assertArrayHasKey('journal:guides', Navigation::sections());

        $this->section('tech')->update(['in_nav' => false]);
        $this->assertCount(6, Navigation::item('news')['children']);

        $this->get('/blog/n1')->assertOk()->assertSee('nav-sub-link is-active', false);
    }

    /** A170 · подменю сворачивается: пункты в одной обёртке, внутри журнала раскрыто, вне — по запомненному состоянию. */
    public function test_journal_submenu_is_collapsible(): void
    {
        $this->makePost('n1', ['section_id' => $this->section('news')->id]);
        $this->get('/blog/n1')->assertOk()
            ->assertSee('class="nav-sub-in"', false)
            ->assertSee("navTree('news', true)", false);
        $this->get('/cards')->assertOk()
            ->assertSee("navTree('news', false)", false)
            ->assertDontSee('nav-tree is-open', false);
    }

    public function test_home_widgets_by_section(): void
    {
        $this->makePost('guide-1', ['title' => 'Как открыть вклад онлайн', 'section_id' => $this->section('guides')->id]);
        $this->makePost('life-1', ['title' => 'Стихи про кофе', 'section_id' => $this->section('life')->id]);

        $this->actingAs($this->admin())->put(route('admin.widgets.save', 'home_main'), ['rows' => json_encode([
            ['type' => 'journal_sections', 'title' => '', 'settings' => ['headlines' => 1]],
            ['type' => 'journal', 'title' => '', 'settings' => ['section' => 'guides', 'count' => 6]],
        ])])->assertRedirect();

        $html = $this->get('/')->assertOk()->assertSee('Разделы журнала')->assertSee('jsec-grid', false)->getContent();
        $this->assertStringContainsString('Гайды', $html);
        $this->assertStringContainsString('Стихи про кофе', $html); // заголовок в плитке «Личное»
        $this->assertStringContainsString(url('/blog/guides'), $html);
    }

    public function test_admin_sections_crud_and_slug_conflicts(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/post-sections')->assertOk()->assertSee('/blog/reviews');
        $this->actingAs($admin)->post('/admin/post-sections', ['name' => 'Кейсы', 'slug' => 'cases', 'sort' => 80, 'is_active' => 1, 'in_nav' => 1])->assertRedirect();
        $this->assertDatabaseHas('post_sections', ['slug' => 'cases']);
        $this->get('/blog/cases')->assertOk()->assertSee('Кейсы');

        // адрес раздела нельзя занять публикацией и наоборот
        $this->makePost('busy-slug');
        $this->actingAs($admin)->post('/admin/post-sections', ['name' => 'Занято', 'slug' => 'busy-slug'])->assertSessionHasErrors('slug');
        $this->actingAs($admin)->post('/admin/posts', ['title' => 'Пост', 'slug' => 'reviews', 'status' => 'draft', 'kind' => 'article'])->assertSessionHasErrors('slug');
        $this->actingAs($admin)->post('/admin/posts', ['title' => 'Guides', 'status' => 'draft', 'kind' => 'article']);
        $this->assertNotSame('guides', Post::withoutGlobalScopes()->where('title', 'Guides')->value('slug'));

        // фильтр «Без раздела» в списке публикаций
        $this->actingAs($admin)->get('/admin/posts?section=none')->assertOk()->assertSee('Материал busy-slug');
    }

    public function test_exchange_round_trip_with_sections(): void
    {
        $ex = app(DataExchange::class);
        $r = $ex->import($ex->parse(json_encode([
            'post_sections' => [['slug' => 'cases', 'name' => 'Кейсы', 'color' => '#112233']],
            'post_categories' => [['slug' => 'banki', 'name' => 'Банки', 'section' => 'reviews']],
            'posts' => [
                ['slug' => 'case-1', 'title' => 'Кейс', 'section' => 'cases', 'status' => 'published', 'published_at' => '2026-11-01 10:00'],
                ['slug' => 'by-rubric', 'title' => 'По рубрике', 'category' => 'banki', 'status' => 'published', 'published_at' => '2026-11-01 10:00'],
                ['slug' => 'bad', 'title' => 'Плохой', 'section' => 'nope'],
            ],
        ]), 'json'), ImportOptions::fromArray([]))->toArray();
        $this->assertSame(1, $r['totals']['error']);
        $this->assertSame('cases', Post::query()->where('slug', 'case-1')->first()->section->slug);
        $this->assertSame('reviews', Post::query()->where('slug', 'by-rubric')->first()->section->slug);

        $reg = app(EntityRegistry::class);
        $rows = $reg->get('posts')->exportQuery([])->get()->map(fn ($p) => $reg->get('posts')->toRow($p))->keyBy('slug');
        $this->assertSame('cases', $rows['case-1']['section']);
        $this->assertSame('reviews', $reg->get('post_categories')->toRow(PostCategory::query()->where('slug', 'banki')->first())['section']);
        $this->assertSame('Кейсы', $reg->get('post_sections')->toRow(PostSection::query()->where('slug', 'cases')->first())['name']);
    }
}
