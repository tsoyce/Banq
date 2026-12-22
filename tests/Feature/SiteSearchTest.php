<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Card;
use App\Models\Country;
use App\Models\DepositProduct;
use App\Models\Page;
use App\Models\PaymentSystem;
use App\Models\Post;
use App\Services\Search\Highlight;
use App\Services\Search\SiteSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** A270–A274 · Поиск по сайту: регистр и ё на SQLite, продукт по имени банка, раскладка, черновики не видны, страница и подсказки. */
class SiteSearchTest extends TestCase
{
    use RefreshDatabase;

    private Bank $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        $kz = Country::where('code', 'KZ')->firstOrFail();
        $this->bank = Bank::create(['country_id' => $kz->id, 'code' => 'HSBK', 'name' => 'Народный Банк Казахстана', 'short_name' => 'Halyk', 'slug' => 'halyk', 'aliases' => ['Халык', 'Halyk Bank'], 'status' => 'active']);
        Bank::create(['country_id' => $kz->id, 'code' => 'OLD', 'name' => 'Закрытый Банк', 'slug' => 'closed', 'status' => 'closed']);
    }

    private function search(string $q, ?string $only = null): array
    {
        return app(SiteSearch::class)->search($q, $only, 10);
    }

    private function titles(array $res, string $type): array
    {
        return array_column($res['groups'][$type]['items'] ?? [], 'title');
    }

    public function test_finds_bank_by_alias_in_any_case(): void
    {
        $this->assertSame(['Halyk'], $this->titles($this->search('ХАЛЫК'), 'banks'));
        $this->assertSame(['Halyk'], $this->titles($this->search('народный'), 'banks'));
        $this->assertSame([], $this->titles($this->search('закрытый'), 'banks'), 'неактивный банк не ищется');
    }

    public function test_product_matches_by_bank_name_and_tier(): void
    {
        $card = Card::create(['bank_id' => $this->bank->id, 'kind' => 'debit', 'name' => 'Золотая', 'slug' => 'halyk-gold', 'is_active' => true]);
        $visa = PaymentSystem::where('code', 'VISA')->firstOrFail();
        $tier = $visa->tiers()->where('is_active', true)->orderByDesc('level')->firstOrFail();
        $card->paymentSystems()->attach($visa->id, ['card_tier_id' => $tier->id]);
        Card::create(['bank_id' => $this->bank->id, 'kind' => 'debit', 'name' => 'Скрытая', 'slug' => 'hidden', 'is_active' => false]);
        DepositProduct::create(['bank_id' => $this->bank->id, 'slug' => 'halyk-saving', 'name' => 'Сберегательный', 'type' => 'savings', 'is_active' => true]);

        $this->assertSame(['Золотая'], $this->titles($this->search('халык золотая'), 'cards'));
        $this->assertSame(['Золотая'], $this->titles($this->search('visa'), 'cards'));
        $this->assertSame(['Золотая'], $this->titles($this->search(mb_strtolower($tier->name)), 'cards'));
        $this->assertSame(['Сберегательный'], $this->titles($this->search('halyk сберегат'), 'deposits'));
        // уровень карты ведёт к лестнице платёжной системы
        $sys = $this->search($tier->name)['groups']['systems']['items'][0];
        $this->assertSame($tier->name, $sys['title']);
        $this->assertStringEndsWith('#tier-'.$tier->code, $sys['url']);
    }

    public function test_posts_published_only_with_yo_and_snippet(): void
    {
        Post::create(['title' => 'Ещё раз про кешбэк', 'slug' => 'cashback', 'status' => 'published', 'published_at' => now()->subDay(),
            'body' => '<p>'.str_repeat('Длинное вступление без сути. ', 10).'Тут про <b>лаунж</b> Priority Pass.</p>']);
        Post::create(['title' => 'Черновик про кешбэк', 'slug' => 'draft', 'status' => 'draft']);
        Post::create(['title' => 'Будущее про кешбэк', 'slug' => 'future', 'status' => 'published', 'published_at' => now()->addDay()]);
        Page::create(['title' => 'О проекте', 'slug' => 'about', 'status' => 'published', 'published_at' => now()->subDay(), 'body' => '<p>Кто пишет про кешбэк</p>']);

        $res = $this->search('еще кэшбек'); // ё и э не важны
        $this->assertSame(['Ещё раз про кешбэк'], $this->titles($res, 'posts'));
        $this->assertStringContainsString('<mark>Ещё</mark>', $res['groups']['posts']['items'][0]['title_html']);

        $hit = $this->search('priority pass')['groups']['posts']['items'][0];
        $this->assertStringStartsWith('…', $hit['snippet']);
        $this->assertStringContainsString('<mark>Priority</mark>', $hit['snippet_html']);
        $this->assertSame(['О проекте'], $this->titles($this->search('кто пишет'), 'pages'));
    }

    public function test_wrong_layout_and_cyrillic_are_retried(): void
    {
        $res = $this->search('[fksr'); // «халык», набранное в английской раскладке
        $this->assertSame('халык', $res['swapped']);
        $this->assertSame(['Halyk'], $this->titles($res, 'banks'));
        $this->assertNull($this->search('halyk')['swapped']);
        $this->bank->update(['aliases' => []]);
        $res = $this->search('халык'); // кириллицей, а банк записан латиницей
        $this->assertSame('halyk', $res['swapped']);
        $this->assertSame(['Halyk'], $this->titles($res, 'banks'));
    }

    public function test_highlight_escapes_html(): void
    {
        $this->assertSame('&lt;b&gt; <mark>Ёлка</mark> и <mark>елка</mark>', Highlight::html('<b> Ёлка и елка', ['елка']));
    }

    public function test_page_and_suggest(): void
    {
        $this->get('/search')->assertOk()->assertSee('Можно искать');
        $this->get('/search?q=halyk')->assertOk()->assertSee('noindex', false)->assertSee('Банки')->assertSee(route('banks.show', $this->bank), false);
        $this->get('/search?q=halyk&type=banks')->assertOk()->assertSee('aria-current="page"', false);
        $this->get('/search?q=zzzqqq')->assertOk()->assertSee('ничего нет');

        $this->getJson('/search/suggest?q=h')->assertOk()->assertJson(['total' => 0]);
        $this->getJson('/search/suggest?q=Халык')->assertOk()
            ->assertJsonPath('groups.0.key', 'banks')
            ->assertJsonPath('groups.0.items.0.url', route('banks.show', $this->bank))
            ->assertJsonPath('all', route('search', ['q' => 'Халык']));
    }

    public function test_header_has_working_search_button(): void
    {
        $this->get('/')->assertOk()->assertSee('href="'.route('search').'" class="search-trigger"', false)->assertSee('sitePalette(', false);
    }

    /** A397 · Порядок выдачи — только по существующим колонкам. SQLite молча принимает "sort" за строку, MySQL падает (поиск «halyk» отдавал 500). */
    public function test_every_order_by_column_exists(): void
    {
        DepositProduct::create(['bank_id' => $this->bank->id, 'slug' => 'halyk-saving', 'name' => 'Сберегательный', 'type' => 'savings', 'is_active' => true]);
        Card::create(['bank_id' => $this->bank->id, 'kind' => 'debit', 'name' => 'Halyk Gold', 'slug' => 'halyk-gold', 'is_active' => true]);
        Post::create(['title' => 'Обзор Halyk', 'slug' => 'halyk-review', 'status' => 'published', 'published_at' => now()]);

        DB::enableQueryLog();
        $res = $this->search('halyk');
        $this->assertArrayHasKey('deposits', $res['groups']);
        $checked = 0;
        foreach (DB::getQueryLog() as $q) {
            $q['query'] = str_replace('`', '"', $q['query']); // A592 · MariaDB берёт имена в обратные кавычки
            if (! preg_match('/from "(\w+)".* order by (.+?)(?: limit|$)/i', $q['query'], $m)) {
                continue;
            }
            foreach (preg_split('/\s*,\s*/', $m[2]) as $part) {
                $col = trim(preg_replace('/\s+(asc|desc)$/i', '', $part), '"');
                $col = str_contains($col, '"."') ? explode('"."', $col)[1] : $col;
                $this->assertTrue(Schema::hasColumn($m[1], $col), "{$m[1]}.{$col} — такой колонки нет");
                $checked++;
            }
        }
        $this->assertGreaterThan(5, $checked);
    }
}
