<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Country;
use App\Models\DepositProduct;
use App\Models\Perk;
use App\Models\Post;
use App\Models\Redirect;
use App\Models\User;
use App\Support\Navigation;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A606–A611 · Уборка витрины: пустые разделы, год у старых статей, условия вклада, скрытая страна, безымянные вклады. */
class StorefrontCleanupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    private function bank(string $code, array $attrs = []): Bank
    {
        return Bank::create($attrs + ['country_id' => Country::where('code', 'KZ')->value('id'), 'code' => $code, 'slug' => strtolower($code), 'name' => 'Банк '.$code]);
    }

    private function deposit(Bank $bank, string $name, array $attrs = [], array $rate = []): DepositProduct
    {
        $p = DepositProduct::create($attrs + ['bank_id' => $bank->id, 'type' => 'savings', 'name' => $name, 'slug' => slug($bank->slug.'-'.$name)]);
        $p->rates()->create($rate + ['currency' => 'KZT', 'rate' => 15, 'effective_rate' => 16, 'valid_from' => today()]);

        return $p;
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_31_010000_clean_up_storefront.php');
    }

    /** @return list<string> */
    private function menu(): array
    {
        $this->app->forgetScopedInstances();

        return collect(Navigation::side())->flatMap(fn ($g) => array_column($g['items'], 'key'))->all();
    }

    public function test_empty_section_leaves_menu_and_sitemap_and_comes_back_with_first_record(): void
    {
        $menu = $this->menu();
        foreach (['packages', 'loans', 'perks', 'reviews'] as $key) {
            $this->assertNotContains($key, $menu);
        }
        $this->assertContains('deposits', $menu);
        $this->get('/')->assertOk()->assertDontSee(route('loans.index'), false)->assertDontSee('Свежие отзывы');
        $this->get('/perks')->assertOk(); // адрес раздела работает и пустым
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('<loc>'.route('perks.index').'</loc>', false);

        Perk::create(['kind' => 'lounge', 'name' => 'Зал Тест', 'slug' => 'zal-test']);
        $this->assertContains('perks', $this->menu());
        $this->assertNotContains('loans', $this->menu());
    }

    public function test_old_post_date_has_year(): void
    {
        $this->assertSame(now()->translatedFormat('j F'), day_format(now()));
        $this->assertSame('5 августа 2020', day_format(now()->setDate(2020, 8, 5)));
        $this->assertSame('', day_format(null));

        $bank = $this->bank('AAA');
        $post = Post::create(['title' => 'Старый обзор', 'slug' => 'old', 'status' => 'published', 'published_at' => now()->setDate(2020, 8, 5),
            'kind' => 'article', 'type' => 'post', 'body' => '<p>x</p>', 'author_id' => User::factory()->create(['role' => 'admin'])->id]);
        \Illuminate\Support\Facades\DB::table('postables')->insert(['post_id' => $post->id, 'postable_type' => 'bank', 'postable_id' => $bank->id]);
        $this->get('/banks/'.$bank->slug)->assertOk()->assertSee('Старый обзор')->assertSee('5 августа 2020');
    }

    public function test_deposit_page_names_its_own_operations(): void
    {
        $p = $this->deposit($this->bank('AAA'), 'Накопительный', ['can_replenish' => true, 'can_withdraw' => false]);
        $this->get('/deposits/'.$p->slug)->assertOk()->assertSee('только пополнение')->assertDontSee('без пополнения и снятия');
        $this->assertSame('Без пополнения и снятия', (new DepositProduct(['can_replenish' => false, 'can_withdraw' => false]))->operationsLabel());
        $this->assertSame('Снятие и пополнение', (new DepositProduct(['can_replenish' => true, 'can_withdraw' => true]))->operationsLabel());
    }

    public function test_migration_hides_country_with_its_banks(): void
    {
        $uz = Country::create(['code' => 'UZ', 'name' => 'Узбекистан', 'currency' => 'UZS', 'is_active' => true]);
        $bank = $this->bank('NBU', ['country_id' => $uz->id]);
        $this->get('/banks/'.$bank->slug)->assertOk();

        $this->migration()->up();
        $this->assertFalse($uz->fresh()->is_active);
        $this->get('/uz/deposits')->assertRedirect(url('/deposits'));
        $this->get('/uz')->assertRedirect(url('/'));
        $this->get('/banks/'.$bank->slug)->assertNotFound();
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/banks/'.$bank->slug, false)->assertDontSee('/uz/', false)->assertDontSee(url('/uz').'<', false);
        $this->get('/')->assertOk()->assertDontSee('Узбекистан');

        $this->migration()->down();
        $this->assertTrue($uz->fresh()->is_active);
        $this->get('/uz/banks')->assertOk()->assertSee('Банк NBU');
    }

    public function test_migration_hides_nameless_deposits_only_where_bank_has_named_ones(): void
    {
        $a = $this->bank('AAA');
        $b = $this->bank('BBB');
        $named = $this->deposit($a, 'Максимальный', rate: ['term_months' => 6]);
        $gone = $this->deposit($a, 'Срочный депозит');
        $withTerm = $this->deposit($a, 'Несрочный депозит', rate: ['term_months' => 12]); // срок указан — это настоящий вклад
        $only = $this->deposit($b, 'Срочный депозит');

        $this->migration()->up();
        $this->assertSame([true, false, true, true], array_map(fn ($p) => $p->fresh()->is_active, [$named, $gone, $withTerm, $only]));
        $this->get('/deposits/'.$gone->slug)->assertRedirect(url('/banks/'.$a->slug));
        $this->get('/deposits/'.$only->slug)->assertOk();

        $this->migration()->down();
        $this->assertTrue($gone->fresh()->is_active);
        $this->assertSame(0, Redirect::where('source', 'cleanup-2026-12')->count());
    }

    public function test_migration_drafts_forgotten_pages_and_turns_badge_off(): void
    {
        app(Settings::class)->set(['beta.enabled' => true]);
        $page = fn (string $slug) => Post::withoutGlobalScopes()->create(['type' => 'page', 'title' => 'Страница '.$slug, 'slug' => $slug, 'body' => '<p>x</p>',
            'status' => 'published', 'published_at' => now()->subYear(), 'author_id' => User::factory()->create()->id]);
        $page('ssylki');
        $page('oferta');

        $this->migration()->up();
        $this->app->forgetScopedInstances();
        $this->assertFalse(settings('beta.enabled'));
        $this->get('/ssylki')->assertNotFound();
        $this->get('/oferta')->assertOk();
    }

    /** A613 · описание сайта не обещает скрытые разделы; свой текст админа остаётся. */
    public function test_description_drops_hidden_sections_but_keeps_own_text(): void
    {
        $m = require database_path('migrations/2026_12_31_020000_drop_empty_sections_from_description.php');
        $value = fn () => \App\Models\Setting::query()->where('key', 'site.description')->value('value');

        app(Settings::class)->set(['site.description' => 'Новости и аналитика о банках: вклады, карты, пакеты услуг, платёжные системы, кредиты, рейтинги и отзывы.']);
        $m->up();
        $this->assertSame(Settings::defaults()['site.description'], $value());

        app(Settings::class)->set(['site.description' => 'Мой текст про кредиты']);
        $m->up();
        $this->assertSame('Мой текст про кредиты', $value());
    }
}
