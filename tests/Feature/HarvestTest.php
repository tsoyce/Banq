<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Card;
use App\Models\Country;
use App\Models\DepositProduct;
use App\Models\DepositRate;
use App\Models\Harvest;
use App\Models\HarvestSource;
use App\Models\User;
use App\Services\Harvest\HarvestManager;
use App\Services\Harvest\TableExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A103–A104 · Сбор данных продуктов: пакет → предпросмотр → очередь → применить / отклонить; таблица со страницы банка. */
class HarvestTest extends TestCase
{
    use RefreshDatabase;

    private Bank $bcc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        $this->bcc = Bank::create(['code' => 'BCC', 'name' => 'Банк ЦентрКредит', 'short_name' => 'BCC', 'country_id' => Country::where('code', 'KZ')->value('id')]);
        Http::preventStrayRequests();
    }

    private function cardBundle(int $cashback = 5): array
    {
        return ['cards' => [['bank' => 'BCC', 'country' => 'KZ', 'slug' => 'bcc-test-card', 'name' => 'Тест Кэшбэк', 'kind' => 'debit', 'annual_fee' => 0, 'cashback_max' => $cashback]]];
    }

    public function test_queue_previews_without_writing_and_apply_writes(): void
    {
        $m = app(HarvestManager::class);
        $h = $m->queue($this->cardBundle(), 'Карты BCC', 'KZ', ['https://www.bcc.kz/cards/']);
        $this->assertNotNull($h);
        $this->assertSame(0, Card::count(), 'в очереди — ничего не записано');
        $this->assertSame(1, $h->report['totals']['created']);
        $this->assertNull($m->queue($this->cardBundle(), 'Повтор', 'KZ'), 'тот же пакет второй раз не ставится');

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.harvest.index'))->assertOk()->assertSee('Карты BCC');
        $this->actingAs($admin)->get(route('admin.harvest.show', $h))->assertOk()->assertSee('bcc-test-card')->assertSee('https://www.bcc.kz/cards/')->assertSee('Применить');
        $this->actingAs($admin)->post(route('admin.harvest.apply', $h))->assertRedirect(route('admin.harvest.show', $h));
        $h->refresh();
        $this->assertSame(['applied', $admin->id], [$h->status, $h->reviewed_by]);
        $this->assertNotNull($h->import_id);
        $this->assertSame('parser', $h->import->source);
        $this->assertSame(5.0, (float) Card::where('slug', 'bcc-test-card')->value('cashback_max'));

        // без изменений — в очередь не попадает; изменилось — дифф «было → стало»
        $this->assertNull($m->queue($this->cardBundle(), 'Снова', 'KZ'));
        $h2 = $m->queue($this->cardBundle(7), 'Кэшбэк вырос', 'KZ');
        $this->assertSame(1, $h2->report['totals']['updated']);
        $this->actingAs($admin)->post(route('admin.harvest.reject', $h2), ['note' => 'не подтвердилось'])->assertRedirect();
        $this->assertSame(['rejected', 'не подтвердилось'], [$h2->fresh()->status, $h2->fresh()->note]);
        $this->assertSame(5.0, (float) Card::where('slug', 'bcc-test-card')->value('cashback_max'), 'отклонённое не пишется');
        $this->actingAs($admin)->post(route('admin.harvest.apply', $h2))->assertSessionHasErrors('harvest');
    }

    public function test_table_source_closes_old_rate_instead_of_overwriting(): void
    {
        $product = DepositProduct::create(['bank_id' => $this->bcc->id, 'slug' => 'bcc-srochnyj', 'name' => 'Срочный', 'type' => 'term', 'currencies' => ['KZT']]);
        DepositRate::create(['deposit_product_id' => $product->id, 'currency' => 'KZT', 'term_months' => 12, 'rate' => 14.0, 'valid_from' => now()->subMonth()->toDateString(), 'source' => 'manual']);
        $html = '<html><body><table id="r"><tr><th>Срок</th><th>Ставка</th><th>ГЭСВ</th></tr><tr><td>6 мес.</td><td>13,5 %</td><td>14,2%</td></tr><tr><td>12 мес.</td><td>15,1 %</td><td>16,0 %</td></tr><tr><td>Итого</td><td>—</td><td></td></tr></table></body></html>';
        Http::fake(['www.bcc.kz/robots.txt' => Http::response("User-agent: *\nAllow: /"), 'www.bcc.kz/*' => Http::response($html)]);

        $src = HarvestSource::create(['name' => 'BCC ставки', 'kind' => 'table', 'url' => 'https://www.bcc.kz/deposits/srochnyj', 'entity' => 'deposit_rates', 'bank_id' => $this->bcc->id,
            'country_id' => $this->bcc->country_id, 'config' => ['selector' => '#r', 'columns' => ['Срок' => 'term_months', 'Ставка' => 'rate', 'ГЭСВ' => 'effective_rate'],
                'constants' => ['product' => 'bcc-srochnyj', 'currency' => 'KZT'], 'percent' => ['term_months', 'rate', 'effective_rate'], 'skip_empty' => 'rate']]);
        $r = app(HarvestManager::class)->run($src);
        $this->assertSame('pending', $r['status'], (string) $r['error']);
        $this->assertSame(1, DepositRate::count(), 'до проверки — старая ставка как есть');

        app(HarvestManager::class)->apply($r['harvest'], null);
        $rates = DepositRate::where('term_months', 12)->orderBy('id')->get();
        $this->assertCount(2, $rates, 'новая ставка не перезаписывает старую');
        $this->assertNotNull($rates[0]->valid_to, 'старая закрыта');
        $this->assertSame(15.1, (float) $rates[1]->rate);
        $this->assertSame(13.5, (float) DepositRate::where('term_months', 6)->value('rate'));
    }

    public function test_table_extractor_and_robots_block(): void
    {
        $rows = (new TableExtractor)->rows('<table><tr><td colspan="2">Заголовок</td></tr><tr><th>Карта</th><th>Кэшбэк</th></tr><tr><td>Gold</td><td>до 5%</td></tr></table>',
            ['header_row' => 1, 'columns' => ['Карта' => 'name', 'Кэшбэк' => 'cashback_max'], 'percent' => ['cashback_max'], 'constants' => ['bank' => 'BCC']]);
        $this->assertSame([['bank' => 'BCC', 'name' => 'Gold', 'cashback_max' => 5.0]], $rows);

        Http::fake(['closed.example.kz/robots.txt' => Http::response("User-agent: *\nDisallow: /")]);
        $src = HarvestSource::create(['name' => 'Закрыт', 'kind' => 'bundle', 'url' => 'https://closed.example.kz/data.json']);
        $this->assertSame('blocked', app(HarvestManager::class)->run($src)['status']);
        $this->assertSame(0, Harvest::count());
    }

    public function test_repository_package_is_valid_and_queues_from_seeded_source(): void
    {
        $this->seed(\Database\Seeders\BankSeeder::class);
        $this->seed(\Database\Seeders\PaymentSystemSeeder::class);
        $m = app(HarvestManager::class);
        $this->assertContains('kz/cards-2026-11.json', $m->dataFiles());
        foreach ($m->dataFiles() as $file) {
            [$bundle, $meta] = $m->parseWithMeta(file_get_contents($m->dataPath($file)), $file);
            $this->assertNotEmpty($meta['sources'], $file.': у пакета должны быть первоисточники');
            $report = app(\App\Services\Exchange\DataExchange::class)->import($bundle, new \App\Services\Exchange\ImportOptions(dryRun: true, country: 'KZ', source: 'parser'));
            $this->assertSame([], $report->errors(), $file);
        }
        $src = HarvestSource::where('kind', 'file')->firstOrFail(); // A105 · миграция ставит источник-пакет
        $r = $m->run($src);
        $this->assertSame('pending', $r['status'], (string) $r['error']);
        $this->assertContains('https://www.bcc.kz/personal/cards/kartakarta/', $r['harvest']->source_urls);
        $this->assertSame(0, Card::count());

        // A342 · декабрьские пакеты: вклады и карты в очередь, банк Jusan переименован только после «Применить»
        $dec = HarvestSource::where('url', 'kz/deposits-2026-12.json')->firstOrFail();
        $r = $m->run($dec);
        $this->assertSame('pending', $r['status'], (string) $r['error']);
        $this->assertSame(13, $r['harvest']->report['stats']['deposit_products']['created'] ?? null);
        $this->assertSame(0, \App\Models\DepositProduct::count());
        $m->apply($r['harvest'], null);
        $this->assertSame('Alatau City Bank', \App\Models\Bank::where('code', 'JUSAN')->value('name'));
        $this->assertSame('pending', $m->run(HarvestSource::where('url', 'kz/cards-2026-12.json')->firstOrFail())['status']);

        // A345 · вторая партия
        $b = $m->run(HarvestSource::where('url', 'kz/deposits-2026-12b.json')->firstOrFail());
        $this->assertSame('pending', $b['status'], (string) $b['error']);
        $this->assertSame(12, $b['harvest']->report['stats']['deposit_products']['created'] ?? null);
        $this->assertSame('pending', $m->run(HarvestSource::where('url', 'kz/cards-2026-12b.json')->firstOrFail())['status']);

        // A348 · третья партия
        $c = $m->run(HarvestSource::where('url', 'kz/deposits-2026-12c.json')->firstOrFail());
        $this->assertSame('pending', $c['status'], (string) $c['error']);
        $this->assertSame(5, $c['harvest']->report['stats']['deposit_products']['created'] ?? null);
        $this->assertSame('pending', $m->run(HarvestSource::where('url', 'kz/cards-2026-12c.json')->firstOrFail())['status']);
    }

    public function test_bulk_run_and_apply_all(): void
    {
        // A349 · «Собрать» выбранные источники из списка и «Применить все» в «Сборе данных»
        $this->seed(\Database\Seeders\BankSeeder::class);
        $this->seed(\Database\Seeders\PaymentSystemSeeder::class);
        $admin = $this->admin();
        $ids = HarvestSource::whereIn('url', ['kz/deposits-2026-12c.json', 'kz/cards-2026-12c.json'])->pluck('id')->all();
        $this->actingAs($admin)->get(route('admin.resource.index', 'harvest-sources'))->assertOk()->assertSee('Собрать');
        $this->actingAs($admin)->post(route('admin.resource.bulk', 'harvest-sources'), ['action' => 'run', 'ids' => $ids])
            ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'на проверку 2'));
        $this->assertSame(2, Harvest::where('status', 'pending')->count());
        $this->actingAs($admin)->get(route('admin.harvest.index'))->assertOk()->assertSee('Применить все · 2');

        $this->actingAs(User::factory()->create(['role' => 'user']))->post(route('admin.harvest.apply-all'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.harvest.apply-all'))->assertRedirect();
        $this->assertSame(0, Harvest::where('status', 'pending')->count());
        $this->assertSame(5, \App\Models\DepositProduct::count());
        $this->assertSame(2, Card::count());
    }

    public function test_uzbekistan_package_creates_country_on_apply(): void
    {
        // A371 · вторая страна: страна, банки и вклады приходят одним пакетом и пишутся только после «Применить»
        $m = app(HarvestManager::class);
        $r = $m->run(HarvestSource::where('url', 'uz/deposits-2026-12.json')->firstOrFail());
        $this->assertSame('pending', $r['status'], (string) $r['error']);
        $this->assertFalse(\App\Models\Country::where('code', 'UZ')->exists());
        $m->apply($r['harvest'], null);
        $uz = \App\Models\Country::where('code', 'UZ')->firstOrFail();
        $this->assertSame(['UZS', true], [$uz->currency, $uz->is_active]);
        $this->assertSame(3, \App\Models\Bank::where('country_id', $uz->id)->count());
        $this->assertSame(15, \App\Models\DepositProduct::whereHas('bank', fn ($q) => $q->where('country_id', $uz->id))->count());
        $this->get('/deposits?country=uz')->assertOk()->assertSee('банков Узбекистана')->assertSee('hamkor-farovon');
        $this->get('/deposits/hamkor-farovon')->assertOk()->assertSee('16');
    }

    public function test_russia_package_creates_country_on_apply(): void
    {
        // A391 · Россия: страна, три банка и пять вкладов одним пакетом
        $m = app(HarvestManager::class);
        $r = $m->run(HarvestSource::where('url', 'ru/deposits-2026-12.json')->firstOrFail());
        $this->assertSame('pending', $r['status'], (string) $r['error']);
        $m->apply($r['harvest'], null);
        $ru = \App\Models\Country::where('code', 'RU')->firstOrFail();
        $this->assertSame(['RUB', true], [$ru->currency, $ru->is_active]);
        $this->assertSame(3, \App\Models\Bank::where('country_id', $ru->id)->count());
        $this->assertSame(5, \App\Models\DepositProduct::whereHas('bank', fn ($q) => $q->where('country_id', $ru->id))->count());
        $this->get('/deposits?country=ru')->assertOk()->assertSee('gpb-novye-dengi');
        $this->get('/deposits/alfa-vklad')->assertOk()->assertSee('13,6');
    }

    public function test_russia_cards_and_kz_batch4_apply(): void
    {
        // A423 · карты и подписки России, вклад ВТБ; вклады Forte/Eurasian, карты SMARTcard и Alğa
        $this->seed(\Database\Seeders\BankSeeder::class);
        $this->seed(\Database\Seeders\PaymentSystemSeeder::class);
        $m = app(HarvestManager::class);
        foreach (['ru/cards-2026-12.json', 'kz/data-2026-12d.json'] as $url) {
            $r = $m->run(HarvestSource::where('url', $url)->firstOrFail());
            $this->assertSame('pending', $r['status'], $url.': '.$r['error']);
            $h = $m->apply($r['harvest'], null);
            $this->assertSame([], array_values(array_filter($h->report['rows'], fn ($row) => $row['action'] === 'error')), $url);
        }
        $this->assertSame(6, Card::whereHas('bank.country', fn ($q) => $q->where('code', 'RU'))->count());
        $this->assertSame(['MIR'], Card::where('slug', 'tbank-black')->firstOrFail()->paymentSystems->pluck('code')->all());
        $this->assertSame(2, \App\Models\ServicePackage::whereHas('bank.country', fn ($q) => $q->where('code', 'RU'))->count());
        $this->assertTrue(Bank::where('code', 'VTB')->exists());
        $this->assertSame(5, DepositProduct::whereIn('slug', ['forte-so-snyatiem', 'forte-sberegatelnyj-bez-snyatiya', 'forte-sberegatelnyj-bez-popolneniya', 'eubank-eurasian-flex', 'eubank-eurasian-plus'])->count());
        $this->get('/deposits/vtb-vygodnoe-nachalo')->assertOk()->assertSee('20');
        $this->get('/deposits/eubank-eurasian-plus')->assertOk()->assertSee('17,38');
        $this->get('/cards/bereke-alga')->assertOk()->assertSee('Alğa');
    }

    public function test_upload_package_and_access(): void
    {
        $json = json_encode(['_sources' => ['https://www.bcc.kz/'], '_note' => 'проверено вручную'] + $this->cardBundle(), JSON_UNESCAPED_UNICODE);
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.harvest.upload'), ['file' => UploadedFile::fake()->createWithContent('cards.json', $json), 'country' => 'KZ'])->assertRedirect();
        $h = Harvest::firstOrFail();
        $this->assertSame(['pending', ['https://www.bcc.kz/'], 'проверено вручную'], [$h->status, $h->source_urls, $h->note]);
        $this->assertSame(0, Card::count());

        $this->actingAs(User::factory()->create(['role' => 'user']))->get(route('admin.harvest.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Сбор данных');
    }

    public function test_file_source_paths_cannot_escape_data_folder(): void
    {
        $src = HarvestSource::create(['name' => 'Хитрый', 'kind' => 'file', 'url' => '../../.env']);
        $r = app(HarvestManager::class)->run($src);
        $this->assertSame('error', $r['status']);
        $this->assertStringContainsString('не найден', $r['error']);
    }
}
