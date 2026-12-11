<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Card;
use App\Models\CardTier;
use App\Models\Perk;
use App\Services\Exchange\DataExchange;
use App\Services\Exchange\ImportOptions;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A367 · плюшки в обмене данных; A368 · список ⇄ таблица в админке. */
class PerkExchangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
    }

    public function test_perks_import_with_links_and_roundtrip(): void
    {
        $bank = Bank::where('code', 'HSBK')->firstOrFail();
        Card::create(['bank_id' => $bank->id, 'kind' => 'debit', 'name' => 'Halyk Infinite', 'slug' => 'halyk-infinite', 'is_active' => true]);
        $x = app(DataExchange::class);

        $bundle = ['perks' => [['name' => 'Priority Pass', 'slug' => 'priority-pass', 'kind' => 'Бизнес-залы', 'provider' => 'Collinson', 'country' => 'KZ',
            'highlights' => ['1300+ залов'], 'links' => ['card:halyk-infinite', ['key' => 'card_tier:visa-infinite', 'visits' => 4, 'terms' => 'для держателя']]]]];
        $dry = $x->import($bundle, new ImportOptions(dryRun: true, country: 'KZ'));
        $this->assertSame([], $dry->errors());
        $this->assertSame(0, Perk::count(), 'проверка ничего не пишет');

        $this->assertSame([], $x->import($bundle, new ImportOptions(country: 'KZ'))->errors());
        $pp = Perk::where('slug', 'priority-pass')->firstOrFail();
        $this->assertSame(['lounge', 'KZ'], [$pp->kind, $pp->country->code]);
        $this->assertSame(2, $pp->links()->count());
        $tierLink = $pp->links()->where('linkable_type', 'card_tier')->firstOrFail();
        $this->assertSame([CardTier::where('slug', 'visa-infinite')->value('id'), 4, 'для держателя'], [$tierLink->linkable_id, $tierLink->visits, $tierLink->terms]);

        // выгрузил → залил: без изменений
        $out = $x->export(['perks']);
        $this->assertSame(0, $x->import($out, new ImportOptions(country: 'KZ'))->total('updated'));

        // links заменяются целиком; несуществующая связь — ошибка строки
        $x->import(['perks' => [['slug' => 'priority-pass', 'links' => ['card:halyk-infinite']]]], new ImportOptions(country: 'KZ'));
        $this->assertSame(1, $pp->links()->count());
        $this->assertNotEmpty($x->import(['perks' => [['slug' => 'priority-pass', 'links' => ['card:nope']]]], new ImportOptions(country: 'KZ'))->errors());
    }

    public function test_list_and_table_switch(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('admin.resource.index', 'perks'))->assertOk()->assertSee(route('admin.exchange.grid', 'perks'), false);
        $this->get(route('admin.exchange.grid', 'perks'))->assertOk()->assertSee(route('admin.resource.index', 'perks'), false);
        $this->get(route('admin.resource.index', 'users'))->assertOk()->assertDontSee('/admin/exchange/grid/', false);
    }
}
