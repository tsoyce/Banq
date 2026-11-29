<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Country;
use App\Services\Autofill\SiteProfile;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A182–A184 · Подстановка по значению поля: банк по сайту, Wikidata, БИН (KZ); источник новостей по адресу сайта. */
class AdminLookupTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = "\x89PNG\r\n\x1a\n0000";

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path('uploads/banks'));
        parent::tearDown();
    }

    public function test_site_profile_parses_brand_icon_color_phone_and_feeds(): void
    {
        $p = SiteProfile::parse(<<<'HTML'
            <html lang="ru-KZ"><head><title>Example Bank — банк для всех | Главная</title>
            <meta name="description" content="Карты и вклады">
            <meta name="theme-color" content="#0a7">
            <link rel="icon" href="/favicon-32.png" sizes="32x32"><link rel="apple-touch-icon" href="/apple.png">
            <link rel="alternate" type="application/rss+xml" title="Новости" href="/press/rss"></head>
            <body><a href="tel:+7 (727) 000-00-00">звонок</a></body></html>
            HTML, 'https://www.example.kz/ru/');

        $this->assertSame('Example Bank', $p['name']);
        $this->assertSame('ru', $p['lang']);
        $this->assertSame('#00AA77', $p['color']);
        $this->assertSame('https://www.example.kz/apple.png', $p['icon']);
        $this->assertSame(['+77270000000'], $p['phones']);
        $this->assertSame('https://www.example.kz/press/rss', $p['feeds'][0]['url']);
    }

    public function test_bank_filled_from_its_website(): void
    {
        Http::fake([
            'examplebank.kz/apple.png' => Http::response(self::PNG, 200, ['Content-Type' => 'image/png']),
            'examplebank.kz/*' => Http::response('<html lang="ru"><head><title>Example Bank | Главная</title><meta name="theme-color" content="#123456"><link rel="apple-touch-icon" href="/apple.png"></head><body><a href="tel:7111">7111</a></body></html>'),
        ]);
        $res = $this->actingAs($this->admin())->postJson('/admin/banks/lookup/site', ['value' => 'examplebank.kz'])->assertOk();

        $res->assertJsonPath('values.website', 'https://examplebank.kz')->assertJsonPath('values.brand_color', '#123456')
            ->assertJsonPath('values.short_name', 'Example Bank')->assertJsonPath('values.phone', '7111');
        $this->assertStringStartsWith('/uploads/banks/example-bank-', $res->json('values.logo'));
        $this->assertFileExists(public_path($res->json('values.logo')));
    }

    public function test_bank_found_in_wikidata(): void
    {
        Http::fake([
            'www.wikidata.org/*' => function ($req) {
                return str_contains($req->url(), 'wbsearchentities')
                    ? Http::response(['search' => [['id' => 'Q1'], ['id' => 'Q2']]])
                    : Http::response(['entities' => [
                        'Q1' => ['id' => 'Q1', 'labels' => ['ru' => ['value' => 'Пример (фильм)']], 'claims' => ['P31' => [['mainsnak' => ['datavalue' => ['value' => ['id' => 'Q11424']]]]]]],
                        'Q2' => ['id' => 'Q2', 'labels' => ['ru' => ['value' => 'Пример Банк']], 'claims' => [
                            'P31' => [['mainsnak' => ['datavalue' => ['value' => ['id' => 'Q22687']]]]],
                            'P856' => [['mainsnak' => ['datavalue' => ['value' => 'https://example.bank']]]],
                            'P571' => [['mainsnak' => ['datavalue' => ['value' => ['time' => '+1993-01-01T00:00:00Z']]]]],
                            'P2627' => [['mainsnak' => ['datavalue' => ['value' => 'exmpkzka']]]],
                            'P1448' => [['mainsnak' => ['datavalue' => ['value' => ['text' => 'АО «Пример Банк»', 'language' => 'ru']]]]],
                        ]],
                    ]]);
            },
        ]);
        $this->actingAs($this->admin())->postJson('/admin/banks/lookup/wiki', ['value' => 'Пример'])->assertOk()
            ->assertJsonPath('values.name', 'Пример Банк')->assertJsonPath('values.legal_name', 'АО «Пример Банк»')
            ->assertJsonPath('values.founded_year', 1993)->assertJsonPath('values.swift', 'EXMPKZKA')->assertJsonPath('values.website', 'https://example.bank');
    }

    public function test_bank_by_kz_bin_and_only_for_kazakhstan(): void
    {
        Http::fake(['old.stat.gov.kz/*' => Http::response(['success' => true, 'obj' => ['bin' => '990740002243', 'name' => 'АО "Пример Банк"', 'katoAddress' => 'Алматы', 'fio' => 'Иванов И.']])]);
        $admin = $this->admin();
        $kz = Country::where('code', 'KZ')->value('id');
        $this->actingAs($admin)->postJson('/admin/banks/lookup/bin', ['value' => '9907 4000 2243', 'country_id' => $kz])->assertOk()
            ->assertJsonPath('values.legal_name', 'АО "Пример Банк"')->assertJsonPath('values.bin', '990740002243');

        $ru = Country::firstOrCreate(['code' => 'RU'], ['name' => 'Россия', 'currency' => 'RUB']);
        $this->actingAs($admin)->postJson('/admin/banks/lookup/bin', ['value' => '990740002243', 'country_id' => $ru->id])->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'только для Казахстана'));
        $this->actingAs($admin)->postJson('/admin/banks/lookup/site', ['value' => ''])->assertStatus(422);
    }

    public function test_news_source_finds_feed_and_owner(): void
    {
        Bank::where('code', 'HSBK')->update(['website' => 'https://halykbank.kz']);
        Http::fake([
            'halykbank.kz/robots.txt' => Http::response('', 404),
            'halykbank.kz/press/rss' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel><title>Halyk — пресс-центр</title><item><title>Новость</title><link>https://halykbank.kz/n/1</link><pubDate>Fri, 27 Nov 2026 10:00:00 +0500</pubDate></item></channel></rss>', 200, ['Content-Type' => 'application/rss+xml']),
            'halykbank.kz/*' => Http::response('<html lang="ru"><head><title>Halyk</title><link rel="alternate" type="application/rss+xml" href="/press/rss"></head></html>'),
        ]);
        $this->actingAs($this->admin())->postJson('/admin/news-sources/lookup/feed', ['value' => 'https://www.halykbank.kz/ru'])->assertOk()
            ->assertJsonPath('values.url', 'https://www.halykbank.kz/press/rss')->assertJsonPath('values.kind', 'rss')
            ->assertJsonPath('values.name', 'Halyk — пресс-центр')->assertJsonPath('values.category', 'bank')
            ->assertJsonPath('values.bank_id', Bank::where('code', 'HSBK')->value('id'))
            ->assertJsonPath('message', fn ($m) => str_contains($m, '1 запись'));
    }

    public function test_lookup_buttons_render_in_forms(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/banks/create')->assertOk()->assertSee('Заполнить с сайта банка')->assertSee('Найти в Wikidata');
        $this->actingAs($admin)->get('/admin/news-sources/create')->assertOk()->assertSee('Найти ленту и заполнить');
    }
}
