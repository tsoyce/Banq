<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Setting;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** A56–A59 · Каркас витрины: знак TA, меню в трёх режимах, подвал, ширина текста статьи. */
class ShellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    public function test_layout_has_brand_nav_modes_drawer_and_footer(): void
    {
        $this->get('/banks')->assertOk()
            ->assertSee('images/brand/ta.svg', false)                  // A56 · знак в логотипе
            ->assertSee('images/brand/favicon.svg', false)
            ->assertSee('images/brand/og.jpg', false)                   // картинка для соцсетей по умолчанию
            ->assertSee("localStorage.getItem('banq.nav')", false)      // A57 · вид меню до отрисовки
            ->assertSee('class="nav-toggle"', false)
            ->assertSee('aria-label="Вид меню"', false)
            ->assertSee('Только иконки')->assertSee('Без меню')
            ->assertSee('Продукты')->assertSee('Банки и системы')
            ->assertSee('class="nav-link is-active"', false)            // «Банки» подсвечены
            ->assertSee('class="drawer"', false)
            ->assertSee('class="site-footer"', false)                   // A58
            ->assertSee('Всё о банках, про банки и иже с ними')
            ->assertSee('<p class="footer-slogan">Всё о банках и про банки</p>', false); // A186
    }

    /** A65 · разделы с одинаковой шапкой (крошки + заголовок), без терминов одной страны. */
    public function test_section_headers_are_unified_and_country_neutral(): void
    {
        foreach (['/banks' => 'Банки', '/ratings' => 'Рейтинги'] as $url => $crumb) {
            $this->get($url)->assertOk()
                ->assertSee('<nav class="text-sm muted flex items-center gap-2">', false)
                ->assertSeeInOrder(['Главная', $crumb])
                ->assertSee('class="text-grad"', false)
                ->assertDontSee('class="kicker"><b>01</b>', false);
        }
        $this->get('/banks')->assertDontSee('второго уровня');
    }

    /** A66 A67 · айдентика вне страниц: favicon.ico, манифест, страницы ошибок; мало просмотров — не показываем. */
    public function test_identity_assets_error_pages_and_quiet_view_counts(): void
    {
        $this->assertGreaterThan(1000, filesize(public_path('favicon.ico')));
        $this->get('/')->assertSee('rel="manifest"', false)->assertSee('media="(prefers-color-scheme: dark)"', false);
        $this->get('/site.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('icons.0.sizes', '192x192')->assertJsonPath('lang', 'ru');

        // A602 · значок приложения: каждая иконка есть и того размера, что обещан; у iPhone и маски Android нет прозрачных углов
        $manifest = $this->get('/site.webmanifest')->json();
        $this->assertSame('#efeff1', $manifest['background_color']);
        $this->assertSame(['any', 'any', 'maskable', 'maskable'], array_column($manifest['icons'], 'purpose'));
        foreach ($manifest['icons'] as $icon) {
            $this->assertStringContainsString('?v=', $icon['src']);
            [$w, $h] = getimagesize(public_path(parse_url($icon['src'], PHP_URL_PATH)));
            $this->assertSame($icon['sizes'], "{$w}x{$h}");
        }
        foreach (['icon-512' => 127, 'icon-maskable-512' => 0, 'icon-maskable-192' => 0, 'apple-touch-icon' => 0] as $file => $alpha) {
            $im = imagecreatefrompng(public_path("images/brand/{$file}.png"));
            $this->assertSame($alpha, (imagecolorat($im, 0, 0) >> 24) & 127, $file);
        }
        foreach ($manifest['shortcuts'] as $shortcut) {
            $this->get($shortcut['url'])->assertOk();
        }
        $this->get('/no-such-page-at-all')->assertNotFound()
            ->assertSee('Страница не найдена')->assertSee('/images/brand/ta.svg', false);

        $few = new Post(['views' => 3]);
        $many = new Post(['views' => 1234]);
        $this->assertNull($few->publicViews());
        $this->assertSame(1234, $many->publicViews());
    }

    public function test_post_layout_auto_explicit_and_reader_switch(): void
    {
        $wideTable = '<table><tr><th>Пакет</th><th>Карты</th><th>Условия</th><th>Лимит</th></tr><tr><td>A</td><td>B</td><td>C</td><td>D</td></tr></table>';
        $narrow = Post::create(['title' => 'Узкая', 'slug' => 'narrow', 'status' => 'published', 'published_at' => now(), 'body' => '<p>Текст</p><table><tr><td>1</td><td>2</td></tr></table>']);
        $wide = Post::create(['title' => 'Тарифы', 'slug' => 'tariffs', 'status' => 'published', 'published_at' => now(), 'body' => '<h2>Тарифы</h2>'.$wideTable]);
        $forced = Post::create(['title' => 'Узкая всегда', 'slug' => 'forced', 'status' => 'published', 'published_at' => now(), 'body' => $wideTable, 'layout' => 'standard']);

        $this->assertSame('standard', $narrow->resolvedLayout());
        $this->assertSame('wide', $wide->resolvedLayout());
        $this->assertSame('standard', $forced->resolvedLayout());

        $this->get('/blog/tariffs')->assertOk()
            ->assertSee('data-width="wide"', false)
            ->assertSee('aria-label="Ширина текста"', false)
            ->assertSee("localStorage.getItem('banq.read')", false);
        $this->get('/blog/narrow')->assertSee('data-width="standard"', false);
    }

    public function test_editor_saves_layout(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.resource.store', 'posts'), ['title' => 'Широкий обзор', 'status' => 'draft', 'kind' => 'article', 'layout' => 'full', 'allow_comments' => 1])
            ->assertRedirect();
        $this->assertSame('full', Post::withoutGlobalScopes()->where('title', 'Широкий обзор')->value('layout'));

        $this->actingAs($this->admin())
            ->post(route('admin.resource.store', 'posts'), ['title' => 'Плохая ширина', 'status' => 'draft', 'kind' => 'article', 'layout' => 'huge'])
            ->assertSessionHasErrors('layout');
    }

    /** A186 · слоган в подвале — своя настройка; пусто — общий слоган. */
    public function test_admin_sets_footer_slogan(): void
    {
        $admin = \App\Models\User::factory()->create(['role' => 'admin']);
        $base = ['site_name' => 'TSOY.IN', 'founded_year' => 2020, 'theme_default' => 'light'];

        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('Слоган в подвале');
        $this->actingAs($admin)->put('/admin/settings', $base + ['site_tagline' => 'Общий', 'footer_slogan' => 'Про банки'])->assertRedirect();
        app()->forgetInstance(Settings::class);
        $this->get('/banks')->assertSee('<p class="footer-slogan">Про банки</p>', false);

        $this->actingAs($admin)->put('/admin/settings', $base + ['site_tagline' => 'Общий', 'footer_slogan' => ''])->assertRedirect();
        app()->forgetInstance(Settings::class);
        $this->get('/banks')->assertSee('<p class="footer-slogan">Общий</p>', false);
    }

    /** A185 · первые значения по умолчанию с «Казахстаном» меняются на общие, свой текст остаётся. */
    public function test_country_free_texts_migration(): void
    {
        $migration = require database_path('migrations/2026_11_29_018500_drop_country_from_site_texts.php');
        Setting::query()->updateOrCreate(['key' => 'site.tagline'], ['value' => 'Banq of Bank — всё о банках Казахстана']);
        Setting::query()->updateOrCreate(['key' => 'site.description'], ['value' => 'Ставки по депозитам, карты, кредиты, рейтинги и новости банков Казахстана.']);
        $migration->up();
        $this->assertSame('Всё о банках, про банки и иже с ними', Setting::query()->where('key', 'site.tagline')->first()->value);
        $this->assertStringNotContainsString('Казахстан', Setting::query()->where('key', 'site.description')->first()->value);

        Setting::query()->where('key', 'site.tagline')->update(['value' => json_encode('Свой слоган')]);
        $migration->up();
        $this->assertSame('Свой слоган', Setting::query()->where('key', 'site.tagline')->first()->value);
    }

    public function test_tagline_migration_replaces_only_old_default(): void
    {
        $migration = require database_path('migrations/2026_11_28_005600_update_default_tagline.php');
        Setting::query()->updateOrCreate(['key' => 'site.tagline'], ['value' => 'Banq of Bank — всё о банках']);
        $migration->up();
        $this->assertSame('Всё о банках, про банки и иже с ними', Setting::query()->where('key', 'site.tagline')->first()->value);

        Setting::query()->where('key', 'site.tagline')->update(['value' => json_encode('Свой слоган')]);
        Cache::forget(Settings::CACHE_KEY);
        $migration->up();
        $this->assertSame('Свой слоган', Setting::query()->where('key', 'site.tagline')->first()->value);
    }
}
