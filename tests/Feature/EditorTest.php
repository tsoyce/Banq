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
}
