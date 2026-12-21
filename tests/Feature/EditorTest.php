<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Services\Exchange\DataExchange;
use App\Services\Exchange\ImportOptions;
use App\Support\Blog\HtmlSanitizer;
use App\Support\Blog\PostRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A575 · Редактор публикаций: таблицы (ширина колонок, выравнивание), ссылки из текста с поиском по сайту, панели редактора. */
class EditorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    private function importDemo(): void
    {
        $ex = app(DataExchange::class);
        foreach (['cards-demo.json', 'blog-demo.json'] as $f) {
            $ex->import($ex->parse(file_get_contents(base_path('tests/fixtures/'.$f)), 'json'), ImportOptions::fromArray([]));
        }
    }

    public function test_sanitizer_keeps_column_widths_and_cell_alignment_only(): void
    {
        // так таблицу отдаёт редактор после перетаскивания границы и кнопки «по правому краю»
        $html = app(HtmlSanitizer::class)->clean(
            '<table style="min-width: 300px"><colgroup><col style="width: 180px; color: red"><col style="min-width: 60px"></colgroup><tbody>'
            .'<tr><th colwidth="180">Банк</th><th colwidth="12a">Ставка</th></tr>'
            .'<tr><td style="background: red; text-align: right">16,5%</td><td style="text-align: justify">x</td><td style="text-align:center;">y</td></tr>'
            .'</tbody></table><h2 id="stavki-i-sroki">Ставки</h2>');

        $this->assertStringContainsString('<col style="width: 180px">', $html);
        $this->assertStringContainsString('<col>', $html);                       // min-width из редактора не нужен сайту
        $this->assertStringContainsString('<th colwidth="180">', $html);
        $this->assertStringContainsString('<th>Ставка</th>', $html);             // мусорная ширина снята
        $this->assertStringContainsString('<td style="text-align: right">16,5%</td>', $html);
        $this->assertStringContainsString('<td>x</td>', $html);                  // justify не из редактора
        $this->assertStringContainsString('<td style="text-align: center">y</td>', $html);
        $this->assertStringNotContainsString('red', $html);
        $this->assertStringContainsString('<table><colgroup>', $html);           // стиль самой таблицы не нужен
        $this->assertStringContainsString('<h2 id="stavki-i-sroki">', $html);    // якорь, на который ссылаются из текста
    }

    public function test_renderer_wraps_table_with_attributes_and_keeps_heading_anchor(): void
    {
        $post = new Post(['body' => '<p><a href="#stavki">к таблице</a></p><h2 id="stavki">Ставки</h2><table class="x"><tbody><tr><td style="text-align: right">16,5%</td></tr></tbody></table>']);
        $html = app(PostRenderer::class)->render($post)['html'];

        $this->assertStringContainsString('<div class="prose-table"><table class="x">', $html);
        $this->assertStringContainsString('<h2 id="stavki">', $html);
        $this->assertStringContainsString('class="num"', $html);
    }

    public function test_lookup_gives_site_paths_and_finds_posts_for_links(): void
    {
        $this->importDemo();
        $admin = $this->admin();

        $card = collect($this->actingAs($admin)->getJson('/admin/blog/lookup?q=Кэшбэк')->assertOk()->json('items'))->firstWhere('key', 'card:demo-bcc-cashback');
        $this->assertSame('/cards/demo-bcc-cashback', $card['url']);

        // без scope=link публикаций нет: в «О ком материал» они не попадают
        $plain = collect($this->actingAs($admin)->getJson('/admin/blog/lookup?q=Как выбрать вклад')->json('items'));
        $this->assertNull($plain->firstWhere('type', 'post'));

        $post = collect($this->actingAs($admin)->getJson('/admin/blog/lookup?scope=link&q=Как выбрать вклад')->json('items'))->firstWhere('type', 'post');
        $this->assertSame('/blog/demo-kak-vybrat-vklad', $post['url']);
        $this->assertFalse($post['linkable']);
    }

    public function test_editor_page_has_slash_menu_and_table_tools(): void
    {
        $this->importDemo();
        $page = $this->actingAs($this->admin())->get('/admin/posts/create')->assertOk();

        $page->assertSee('data-post-editor', false)
            ->assertSee('class="ed-bar"', false)              // липкая полоса с «Опубликовать»
            ->assertSee('ed-slash', false)                    // меню «/»
            ->assertSee('Строка выше')->assertSee('Столбец справа')->assertSee('Удалить столбец')
            ->assertSee('Объединить выделенные ячейки или разделить')
            ->assertSee('По правому краю')
            ->assertSee('Адрес или поиск по сайту')
            ->assertSee('Видео YouTube');

        $this->actingAs($this->admin())->get('/admin/pages/create')->assertOk()->assertSee('ed-slash', false);
    }

    /** A576 · выравнивание абзаца и заголовка — только center/right; спойлер details/summary проходит санитайзер */
    public function test_sanitizer_keeps_text_align_and_details(): void
    {
        $html = app(HtmlSanitizer::class)->clean(
            '<p style="text-align: center; color: red">a</p><p style="text-align: left">b</p><h2 style="text-align:right" id="x">c</h2>'
            .'<details open onclick="x()"><summary>Вопрос?</summary><p>Ответ.</p></details>');

        $this->assertStringContainsString('<p style="text-align: center">a</p>', $html);
        $this->assertStringContainsString('<p>b</p>', $html);
        $this->assertStringContainsString('<h2 style="text-align: right" id="x">c</h2>', $html);
        $this->assertStringContainsString('<details><summary>Вопрос?</summary><p>Ответ.</p></details>', $html);
    }

    /** A576 · в редактор — одним щелчком с сайта и из админки; A578 · кнопка стала меню «Добавить», как у WordPress */
    public function test_write_button_on_site_and_editor_tools(): void
    {
        $this->importDemo();
        $create = route('admin.resource.create', 'posts');
        $site = $this->actingAs($this->admin())->get('/')->assertOk();
        $site->assertSee('href="'.$create.'" class="btn btn-ghost !p-2.5 add-menu-btn"', false); // щелчок по кнопке — сразу новая публикация
        $site->assertSee('href="'.route('admin.resource.create', 'pages').'" role="menuitem"', false)
            ->assertSee('href="'.route('admin.resource.create', 'deposits').'" role="menuitem"', false)
            ->assertSeeInOrder(['Публикацию', 'Страницу', 'В каталог', 'Вклад', 'Карту']);
        $this->actingAs($this->admin())->get('/admin')->assertOk()->assertSee('href="'.$create.'" class="admin-top-btn add-menu-btn"', false);

        $this->actingAs($this->admin())->get('/admin/posts/create')->assertOk()
            ->assertSee('ed-cm', false)->assertSee('Структура')->assertSee('Спойлер')
            ->assertSee('add-menu-btn', false) // A578 · и в редакторе: следующая страница или вклад — из того же меню
            ->assertSee('ed-grip', false)->assertSee('ed-find', false); // ручка блока, поиск с заменой

        // гостю и читателю меню «Добавить» не показывается
        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee('add-menu-btn', false);
    }

    /** A578 · живые карточки: любой вид продукта, вид «карточка», сравнение; пустые счётчики не показываются */
    public function test_live_cards_cover_all_types_and_compare(): void
    {
        $this->importDemo();
        $cards = \App\Models\Card::query()->where('is_active', true)->limit(2)->get();
        $tier = \App\Models\CardTier::query()->where('is_active', true)->firstOrFail();
        $r = app(\App\Support\Blog\PostRenderer::class);

        $card = $r->embed('card', $cards[0]->slug, 'card');
        $this->assertStringContainsString('class="embed-card"', $card);
        $this->assertStringContainsString(e($cards[0]->name), $card);
        $this->assertStringContainsString('class="embed"', $r->embed('card_tier', $tier->slug ?? $tier->code));

        $cmp = $r->compare(['card:'.$cards[0]->slug, 'card:'.$cards[1]->slug]);
        $this->assertStringContainsString('embed-compare', $cmp);
        $this->assertStringContainsString(e($cards[0]->name), $cmp);
        $this->assertStringContainsString(e($cards[1]->name), $cmp);
        $this->assertStringContainsString('class="embed"', $r->compare(['card:'.$cards[0]->slug, 'card:nope'])); // один живой — строкой
        $this->assertSame('', $r->compare(['card:nope']));

        // «0 карт в каталоге» — дыра, а не цифра
        $perk = \App\Models\Perk::create(['kind' => 'lounge', 'name' => 'Зал Тест', 'slug' => 'zal-test', 'is_active' => true]);
        $this->assertSame([], \App\Support\Blog\EmbedCard::for('perk', $perk->slug)['figures']);

        // санитайзер: сравнение 2–4 вида type:slug, вид только row|card
        $clean = app(HtmlSanitizer::class)->clean('<div data-embed="compare" data-items="card:a,deposit:b" data-slug="x"></div><div data-embed="perk" data-slug="zal-test" data-view="huge"></div><div data-embed="compare" data-items="card:a"></div>');
        $this->assertStringContainsString('<div data-embed="compare" data-items="card:a,deposit:b"></div>', $clean);
        $this->assertStringContainsString('<div data-embed="perk" data-slug="zal-test"></div>', $clean);
        $this->assertStringNotContainsString('data-items="card:a"></div>', $clean);

        // поиск вставки: вид без запроса — весь список этого вида, а не шесть первых
        $items = $this->actingAs($this->admin())->getJson('/admin/blog/lookup?type=card&browse=1')->assertOk()->json('items');
        $this->assertSame(\App\Models\Card::count() > 24 ? 24 : \App\Models\Card::count(), count($items));
        $this->assertTrue(collect($items)->every(fn ($i) => $i['embeddable']));
        $this->assertSame([], $this->actingAs($this->admin())->getJson('/admin/blog/lookup?type=card')->json('items')); // без browse и запроса — пусто, как раньше
    }

    /** A577 · картинка: размер и обтекание; цвет текста и маркера из палитры; ссылка-кнопка; колонки 2–3 */
    public function test_sanitizer_keeps_wordpress_level_blocks(): void
    {
        $html = app(HtmlSanitizer::class)->clean(
            '<img src="/a.png" data-size="m" data-align="left"><img src="/b.png" data-size="xl" data-align="center">'
            .'<p><span data-color="red">red</span> <span data-color="#f00" style="color:red">x</span> <mark data-color="green">m</mark>'
            .' <a href="/deposits" data-button="">Вклады</a> <a href="/x" data-button="evil">y</a></p>'
            .'<div data-columns="9"><div data-column="" class="z"><p>A</p></div><p>лишнее</p><div data-column><p>B</p></div></div>'
            .'<div data-column><p>колонка вне колонок</p></div>');

        $this->assertStringContainsString('data-size="m" data-align="left"', $html);
        $this->assertStringNotContainsString('xl', $html);
        $this->assertStringNotContainsString('center', $html);
        $this->assertStringContainsString('<span data-color="red">red</span>', $html);
        $this->assertStringContainsString('<span>x</span>', $html);
        $this->assertStringContainsString('<mark data-color="green">m</mark>', $html);
        $this->assertStringContainsString('<a href="/deposits" data-button="">Вклады</a>', $html);
        $this->assertStringContainsString('<a href="/x">y</a>', $html);
        $this->assertStringContainsString('<div data-columns="2"><div data-column=""><p>A</p></div><div data-column=""><p>B</p></div></div>', $html);
        $this->assertStringNotContainsString('лишнее', $html);
        $this->assertStringContainsString('<p>колонка вне колонок</p>', $html);
        $this->assertStringNotContainsString('<div data-column=""><p>колонка', $html);
    }
}
