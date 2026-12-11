<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Country;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A374 · Адреса с префиксом страны: /uz/banks, canonical и hreflang, переключатель, карта сайта. */
class CountryUrlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
        $uz = Country::create(['code' => 'UZ', 'name' => 'Узбекистан', 'currency' => 'UZS', 'is_active' => true]);
        Bank::create(['country_id' => $uz->id, 'code' => 'NBU', 'slug' => 'nbu', 'name' => 'Национальный банк Узбекистана']);
    }

    public function test_prefix_picks_country_and_remembers_it(): void
    {
        $this->get('/uz/banks')->assertOk()->assertSee('Национальный банк Узбекистана')->assertCookie('banq_country', 'uz');
        $this->get('/uz')->assertOk();
        $this->get('/xx/banks')->assertNotFound();
    }

    /** Отдельный тест: контроллер с рейтингом банков в тесте живёт между запросами, на боевом каждый показ — новый процесс. */
    public function test_other_prefix_shows_other_country(): void
    {
        $this->get('/kz/banks')->assertOk()->assertDontSee('Национальный банк Узбекистана');
    }

    public function test_catalog_has_canonical_and_hreflang(): void
    {
        $html = $this->get('/uz/deposits')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/uz/deposits').'">', $html);
        $this->assertStringContainsString('hreflang="ru-KZ" href="'.url('/kz/deposits').'"', $html);
        $this->assertStringContainsString('hreflang="x-default" href="'.url('/deposits').'"', $html);
        // переключатель страны в каталоге ведёт на адрес страны
        $this->assertStringContainsString('href="'.url('/kz/deposits').'"', $html);
        // не каталог — без hreflang
        $this->assertStringNotContainsString('hreflang', $this->get('/changelog')->getContent());
    }

    public function test_service_paths_are_not_prefixed(): void
    {
        $this->get('/uz/admin')->assertNotFound();
        $this->get('/uz/login')->assertNotFound();
    }

    public function test_sitemap_lists_country_catalogs(): void
    {
        $this->get('/sitemap.xml')->assertOk()->assertSee(url('/uz/deposits'), false)->assertSee(url('/kz/banks'), false);
    }

    public function test_single_country_has_no_hreflang(): void
    {
        Country::where('code', 'UZ')->update(['is_active' => false]);
        $this->assertStringNotContainsString('hreflang', $this->get('/deposits')->assertOk()->getContent());
    }
}
