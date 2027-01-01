<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Post;
use App\Models\User;
use App\Models\Widget;
use App\Widgets\WidgetRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A60–A63 · Виджеты: набор по умолчанию, главная-портал (Hero, большие цифры, лента), экран админки. */
class WidgetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    private function makePost(string $slug, array $attrs = []): Post
    {
        return Post::create($attrs + ['title' => 'Заголовок '.$slug, 'slug' => $slug, 'status' => 'published', 'published_at' => now()->subHour(), 'kind' => 'news']);
    }

    private function save(string $area, array $rows, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->admin())->put(route('admin.widgets.save', $area), ['rows' => json_encode($rows)]);
    }

    public function test_home_renders_default_widgets_without_deposit_bias(): void
    {
        $this->makePost('one', ['is_featured' => true, 'title' => 'Главная новость дня']);
        $this->makePost('two', ['title' => 'Вторая новость', 'published_at' => now()->subHours(2)]);

        $this->get('/')->assertOk()
            ->assertSee('class="hero', false)->assertSee('heroSlider(', false)
            ->assertSee('Главная новость дня')
            ->assertDontSee('best-rate', false)         // A616 · ставок нет — рядом список «Главное»
            ->assertSee('hero-list', false)->assertSee('Ставок по вкладам пока нет')
            ->assertDontSee('pulse-empty', false)       // A617 · «Большие цифры» больше не в наборе по умолчанию
            ->assertDontSee('Все вклады Казахстана')   // старый герой «про вклады»
            ->assertDontSee('Halyk депозит');           // и захардкоженные «Сейчас ищут»
    }

    /** A68 · пульс показывает только цифры, которые есть; слайдер не держит «is-on» у первого пункта. */
    public function test_pulse_hides_empty_numbers_and_hero_classes_toggle(): void
    {
        (new \Database\Seeders\BankSeeder)->run();
        $this->makePost('one', ['is_featured' => true]);
        $this->makePost('two', ['published_at' => now()->subHour()]);

        $this->homeWidgets(['hero', []], ['pulse', []]);
        $html = $this->get('/')->assertOk()->assertSee('class="pulse" data-count=', false)
            ->assertDontSee('pulse-empty', false)->assertDontSee('данные скоро')->getContent();
        $this->assertStringNotContainsString(">0</span></span>", $html);
        $this->assertStringContainsString(":class=\"{ 'is-on': cur === 0 }\"", $html);
        $this->assertStringNotContainsString("&& 'is-on'", $html);
    }

    public function test_hero_takes_featured_first_and_news_does_not_repeat_them(): void
    {
        $this->makePost('old-main', ['is_featured' => true, 'title' => 'Старое главное', 'published_at' => now()->subDays(3)]);
        $this->makePost('fresh', ['title' => 'Свежая новость']);
        $this->save('home_top', [['type' => 'hero', 'title' => '', 'settings' => ['count' => 1, 'source' => 'mixed', 'interval' => 7, 'list' => true], 'is_active' => true]]);
        $this->save('home_main', [['type' => 'news', 'title' => 'Лента', 'settings' => ['count' => 5, 'kind' => ''], 'is_active' => true]]);

        $html = $this->get('/')->assertOk()->getContent();
        $hero = substr($html, strpos($html, 'class="hero'), 4000);
        $this->assertStringContainsString('Старое главное', $hero);
        $start = strpos($html, 'class="news-list');
        $news = substr($html, $start, strpos($html, '</ol>', $start) - $start);
        $this->assertStringNotContainsString('Старое главное', $news, 'главное не повторяется в ленте');
        $this->assertStringContainsString('Свежая новость', $news);
    }

    public function test_several_featured_posts_are_allowed(): void
    {
        $this->actingAs($this->admin());
        foreach (['А', 'Б'] as $t) {
            $this->post(route('admin.resource.store', 'posts'), ['title' => 'Главное '.$t, 'status' => 'published', 'kind' => 'news', 'is_featured' => 1, 'allow_comments' => 1]);
        }
        $this->assertSame(2, Post::query()->where('is_featured', true)->count());
    }

    public function test_admin_reorders_header_adds_link_and_resets(): void
    {
        $this->actingAs($this->admin())->get(route('admin.widgets.index', ['area' => 'header']))->assertOk()
            ->assertSee('widgetEditor(', false)->assertSee('набор по умолчанию');

        $this->save('header', [
            ['type' => 'section', 'title' => '', 'settings' => ['key' => 'cards'], 'is_active' => true],
            ['type' => 'link', 'title' => 'Подкаст', 'settings' => ['url' => '/podcast', 'icon' => 'rss'], 'is_active' => true],
            ['type' => 'section', 'title' => 'Новости', 'settings' => ['key' => 'news'], 'is_active' => true],
            ['type' => 'section', 'title' => '', 'settings' => ['key' => 'banks'], 'is_active' => false],
        ])->assertRedirect(route('admin.widgets.index', ['area' => 'header']));

        $this->assertSame(4, Widget::query()->where('area', 'header')->count());
        $pills = collect(app(\App\Support\Navigation::class)::header())->pluck('label')->all();
        $this->assertSame(['Карты', 'Подкаст', 'Новости'], $pills);

        $this->actingAs($this->admin())->delete(route('admin.widgets.reset', 'header'))->assertRedirect();
        $this->assertSame(0, Widget::query()->where('area', 'header')->count());
        $this->assertSame('Журнал', \App\Support\Navigation::header()[0]['label']);
    }

    public function test_sidebar_headings_start_groups(): void
    {
        $this->save('sidebar', [
            ['type' => 'section', 'settings' => ['key' => 'home']],
            ['type' => 'heading', 'title' => 'Мои разделы', 'settings' => []],
            ['type' => 'section', 'settings' => ['key' => 'cards']],
            ['type' => 'heading', 'title' => 'Пустая группа', 'settings' => []],
        ]);
        $groups = \App\Support\Navigation::side();
        $this->assertSame([null, 'Мои разделы'], array_column($groups, 'title'));
        $this->get('/banks')->assertSee('Мои разделы')->assertDontSee('Пустая группа');
    }

    public function test_validation_rejects_wrong_type_option_and_url(): void
    {
        $this->save('header', [['type' => 'hero', 'settings' => []]])->assertSessionHasErrors('rows');
        $this->save('home_main', [['type' => 'news', 'settings' => ['kind' => 'nope']]])->assertSessionHasErrors('rows');
        $this->save('sidebar', [['type' => 'link', 'title' => 'x', 'settings' => ['url' => 'javascript:alert(1)', 'icon' => 'link']]])->assertSessionHasErrors('rows');
        $this->save('home_main', [['type' => 'news', 'settings' => ['count' => 999]]])->assertSessionHasNoErrors();
        $this->assertSame(20, Widget::query()->where('area', 'home_main')->first()->settings['count']); // зажато в границы
        $this->assertSame(0, Widget::query()->whereIn('area', ['header', 'sidebar'])->count());
    }

    public function test_country_rows_and_restricted_staff(): void
    {
        $other = Country::query()->create(['code' => 'UZ', 'name' => 'Узбекистан', 'currency' => 'UZS', 'slug' => 'uz', 'is_active' => true]);
        $this->save('home_aside', [
            ['type' => 'html', 'title' => 'Только для другой страны', 'settings' => ['html' => '<p>Привет</p>', 'card' => true], 'country_id' => $other->id],
            ['type' => 'html', 'title' => 'Для всех стран', 'settings' => ['html' => '<p>Всем <script>alert(1)</script></p>', 'card' => true]],
        ]);
        $this->get('/')->assertSee('Для всех стран')->assertDontSee('Только для другой страны')->assertDontSee('<script>alert', false);

        $editor = User::factory()->create(['role' => 'editor']);
        $editor->forceFill(['admin_countries' => [$other->id]])->save();
        $this->actingAs($editor)->get(route('admin.widgets.index'))->assertForbidden();
        $this->save('header', [], $editor)->assertForbidden();
    }

    public function test_defaults_cover_every_area_with_known_types(): void
    {
        $reg = app(WidgetRegistry::class);
        foreach (array_keys($reg->areas()) as $area) {
            $this->assertNotEmpty($reg->defaults($area), $area);
            foreach ($reg->defaults($area) as [$type]) {
                $this->assertArrayHasKey($type, $reg->typesFor($area), "$area: $type");
            }
        }
    }
}
