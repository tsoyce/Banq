<?php

namespace Tests\Feature;

use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** A400–A402 · Краулеры на фильтрах: robots.txt, noindex, один адрес на набор фильтров, потолок частоты. */
class BotCrawlTest extends TestCase
{
    use RefreshDatabase;

    private const GPTBOT = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.3; +https://openai.com/gptbot';

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
        RateLimiter::clear('bots:127.0.0.1');
    }

    public function test_robots_closes_query_strings_but_not_pages(): void
    {
        $this->get('/robots.txt')->assertOk()
            ->assertSee('Disallow: /*?', false)
            ->assertSee('Allow: /*?page=', false);
    }

    public function test_filtered_page_is_noindex_and_clean_page_is_not(): void
    {
        $this->get('/banks?can[]=cards')->assertOk()->assertSee('<meta name="robots" content="noindex,follow">', false);
        $this->get('/banks')->assertOk()->assertDontSee('noindex', false);
    }

    public function test_filter_links_are_nofollow_and_canonical(): void
    {
        $html = $this->get('/banks?can[]=cards')->assertOk()->getContent();
        $this->assertStringContainsString('rel="nofollow" href="', $html);
        // включение «Счета» к «Картам» даёт порядок перечисления: accounts раньше cards — без 301 по ссылке
        $this->assertStringContainsString(e(route('banks.index', ['can' => ['accounts', 'cards']])), $html);
    }

    public function test_permuted_filters_redirect_to_one_address(): void
    {
        $this->get('/banks?can[]=salary&can[]=cards&can[]=cards&sort=objective&kind=nope')
            ->assertStatus(301)
            ->assertRedirect(route('banks.index', ['can' => ['cards', 'salary']]));
        $this->get('/banks?can[]=cards&can[]=salary')->assertOk();
        $this->get('/banks?sort=rate')->assertOk();
    }

    public function test_bot_on_filters_is_throttled(): void
    {
        config(['banq.bots.per_minute' => 3]);
        foreach (range(1, 3) as $i) {
            $this->withHeader('User-Agent', self::GPTBOT)->get('/banks?sort=rate')->assertOk();
        }
        $this->withHeader('User-Agent', self::GPTBOT)->get('/banks?sort=name')->assertStatus(429)->assertHeader('Retry-After');
        // чистые адреса и посетители не ограничиваются
        $this->withHeader('User-Agent', self::GPTBOT)->get('/banks')->assertOk();
        $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)')->get('/banks?sort=name')->assertOk();
    }
}
