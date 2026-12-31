<?php

namespace Tests\Feature;

use App\Admin\Navigation;
use App\Admin\ResourceRegistry;
use App\Models\AuthorRating;
use App\Models\Country;
use App\Models\Harvest;
use App\Models\HarvestSource;
use App\Models\NewsSource;
use App\Models\Perk;
use App\Services\Harvest\HarvestManager;
use App\Services\Search\SiteSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** A360–A366 · проверка логики и функционала: карта docs/MAP.md не отстаёт от кода, найденные разрывы закрыты. */
class FunctionalMapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    /** A366 · новый ресурс админки, пункт меню или страница витрины без строки в карте — красный. */
    public function test_map_mentions_every_admin_section_and_public_page(): void
    {
        $map = file_get_contents(base_path('docs/MAP.md'));

        foreach (app(ResourceRegistry::class)->keys() as $key) {
            $this->assertStringContainsString('`'.$key.'`', $map, "ресурса админки «{$key}» нет в docs/MAP.md");
        }
        $this->actingAs($this->admin());
        foreach (app(Navigation::class)->items() as $item) {
            $this->assertStringContainsString($item['label'], $map, "пункта меню админки «{$item['label']}» нет в docs/MAP.md");
        }
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if ($name === '' || ! in_array('GET', $route->methods(), true) || preg_match('/^(admin|install|api|sso|storage)\./', $name)) {
                continue;
            }
            $this->assertMatchesRegularExpression('/`'.preg_quote($name, '/').'`/u', $map, "страницы витрины «{$name}» нет в docs/MAP.md");
        }
    }

    /** A360 · пакет из репозитория, который ни разу не собирали, планировщик ставит на проверку сам; применяет человек. */
    public function test_repository_package_is_collected_by_scheduler_until_first_run(): void
    {
        $src = HarvestSource::where('kind', 'file')->where('url', 'kz/cards-2026-12.json')->firstOrFail();
        $this->assertNull($src->last_run_at);
        $this->assertTrue($src->isDue());

        app(HarvestManager::class)->runDue();
        $this->assertNotNull($src->refresh()->last_run_at);
        $this->assertFalse($src->isDue(), 'после первого сбора — только по кнопке (frequency manual)');
        $this->assertTrue(Harvest::pending()->where('harvest_source_id', $src->id)->exists());

        $off = HarvestSource::create(['name' => 'Выключенный', 'kind' => 'file', 'url' => 'kz/cards-2026-11.json', 'frequency' => 'manual', 'is_active' => false]);
        $this->assertFalse($off->isDue());
    }

    /** A361 · в карте сайта — плюшки, опубликованные авторские рейтинги, разделы журнала и списки. */
    public function test_sitemap_lists_perks_author_ratings_and_sections(): void
    {
        $perk = Perk::create(['kind' => 'lounge', 'name' => 'Priority Pass', 'slug' => 'priority-pass-test']);
        $live = AuthorRating::create(['title' => 'Живой', 'slug' => 'live-rating', 'status' => 'published', 'published_at' => now()->subDay()]);
        AuthorRating::create(['title' => 'Черновик', 'slug' => 'draft-rating', 'status' => 'draft']);

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        foreach ([$perk->url(), $live->url(), route('perks.index'), route('ratings.author'), route('compare.index'), url('/blog/news')] as $loc) {
            $this->assertStringContainsString('<loc>'.$loc.'</loc>', $xml);
        }
        $this->assertStringNotContainsString('draft-rating', $xml);
        $this->assertStringNotContainsString('<loc>'.route('reviews.index').'</loc>', $xml); // A606 · отзывов ещё нет
    }

    /** A362 · «Собрать» у отмеченных источников новостей. */
    public function test_news_sources_bulk_collect(): void
    {
        Http::fake(['news.example.kz/robots.txt' => Http::response('', 404), 'news.example.kz/*' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel><title>x</title></channel></rss>')]);
        $s = NewsSource::create(['name' => 'Лента', 'url' => 'https://news.example.kz/rss', 'country_id' => Country::where('code', 'KZ')->value('id'), 'kind' => 'rss', 'category' => 'media']);

        $this->actingAs($this->admin())->post(route('admin.resource.bulk', 'news-sources'), ['action' => 'run', 'ids' => [$s->id]])
            ->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, 'Собрано из 1'));
        $this->assertNotNull($s->refresh()->last_fetched_at);
    }

    /** A363 · обзор админки показывает очереди сборщиков. */
    public function test_dashboard_lists_collector_queues(): void
    {
        $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Сборы данных ждут проверки')->assertSee('Источники данных ни разу не собраны')->assertSee('Новости рынка ждут проверки');
    }

    /** A364 · поиск находит плюшки и опубликованные авторские рейтинги. */
    public function test_search_finds_perks_and_author_ratings(): void
    {
        Perk::create(['kind' => 'lounge', 'name' => 'DragonPass', 'slug' => 'dragonpass-test', 'summary' => 'Бизнес-залы аэропортов']);
        AuthorRating::create(['title' => 'Рейтинг цифровых банков', 'slug' => 'digital-live', 'lead' => 'Приложения и онлайн', 'status' => 'published', 'published_at' => now()->subDay()]);

        $res = app(SiteSearch::class)->search('dragonpass', null, 10);
        $this->assertSame('DragonPass', $res['groups']['perks']['items'][0]['title'] ?? null);
        $res = app(SiteSearch::class)->search('цифровых', null, 10);
        $this->assertSame('Рейтинг цифровых банков', $res['groups']['ratings']['items'][0]['title'] ?? null);
    }

    /** Отзыв только о банке (A18) не используется с A90: один путь — /reviews/{вид}/{адрес}. */
    public function test_legacy_bank_review_route_is_gone(): void
    {
        $this->assertFalse(Route::has('reviews.store'));
        $this->assertTrue(Route::has('reviews.save'));
    }
}
