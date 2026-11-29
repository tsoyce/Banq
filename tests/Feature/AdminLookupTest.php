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

/** A182–A184, A240–A243 · Подстановка по значению поля: банк по сайту, Wikidata, рег. номеру (GLEIF); источник новостей; логотип и продукты банка. */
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

    /** A243 · Рег. номер ищется в GLEIF: юр. название из капса, SWIFT без XXX, номер любой страны. */
    public function test_bank_by_registry_number_in_gleif(): void
    {
        Http::fake(['api.gleif.org/*' => fn ($req) => ! str_contains($req->url(), '980640000093') ? Http::response(['data' => []]) : Http::response(['data' => [['attributes' => [
            'lei' => '253400SLU3Z4KE4LLA03', 'bic' => ['KCJBKZKXXXX'],
            'entity' => ['legalName' => ['name' => 'АКЦИОНЕРНОЕ ОБЩЕСТВО "БАНК ЦЕНТРКРЕДИТ"', 'language' => 'kk'], 'otherNames' => [],
                'registeredAs' => '980640000093', 'jurisdiction' => 'KZ', 'status' => 'ACTIVE',
                'legalAddress' => ['city' => 'ALMATY', 'addressLines' => ['38, AL-FARABI AVE.']]],
        ]]]])]);
        $admin = $this->admin();
        $this->actingAs($admin)->postJson('/admin/banks/lookup/bin', ['value' => '9806 4000 0093', 'country_id' => Country::where('code', 'KZ')->value('id')])->assertOk()
            ->assertJsonPath('values.legal_name', 'АО «Банк Центркредит»')->assertJsonPath('values.bin', '980640000093')
            ->assertJsonPath('values.swift', 'KCJBKZKX')->assertJsonPath('message', fn ($m) => str_contains($m, 'Almaty'));
        Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), 'filter[entity.registeredAs]=980640000093'));

        $this->actingAs($admin)->postJson('/admin/banks/lookup/bin', ['value' => '1027700132195'])->assertOk()
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'нет организации'));
        $this->actingAs($admin)->postJson('/admin/banks/lookup/site', ['value' => ''])->assertStatus(422);
    }

    /** A241 · Логотип: файлом, ссылка на чужой сайт скачивается при сохранении, знак с картинкой выводится на сайте. */
    public function test_bank_logo_upload_and_external_link_saved_locally(): void
    {
        $bank = Bank::where('code', 'HSBK')->firstOrFail();
        $admin = $this->admin();
        $form = fn (array $extra) => $extra + $bank->only(['country_id', 'code', 'name', 'status']) + ['kind' => 'universal'];

        Http::fake(['cdn.example.kz/*' => Http::response(self::PNG, 200, ['Content-Type' => 'image/png'])]);
        $this->actingAs($admin)->put('/admin/banks/'.$bank->id, $form(['logo' => 'https://cdn.example.kz/logo.png']))->assertRedirect();
        $this->assertStringStartsWith('/uploads/banks/', $bank->fresh()->logo);

        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('halyk.png', self::PNG);
        $this->actingAs($admin)->put('/admin/banks/'.$bank->id, $form(['logo' => '', 'logo__upload' => $file]))->assertRedirect();
        $logo = $bank->fresh()->logo;
        $this->assertStringStartsWith('/uploads/banks/halyk', $logo);
        $this->assertStringContainsString('has-logo', (string) $bank->fresh()->markHtml());
        $this->get(route('banks.show', $bank))->assertOk()->assertSee($logo, false);
    }

    /** A240 · В карточке банка — все его продукты вкладками со ссылками. */
    public function test_bank_aside_lists_all_product_kinds(): void
    {
        $bank = Bank::where('code', 'HSBK')->firstOrFail();
        $this->actingAs($this->admin())->get('/admin/banks/'.$bank->id.'/edit')->assertOk()
            ->assertSee('Продукты банка')->assertSee('Карты')->assertSee('Пакеты')->assertSee('Кредиты')
            ->assertSee(route('admin.resource.create', ['cards', 'bank' => $bank->id]), false)
            ->assertSee('Найти по номеру (GLEIF)');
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
