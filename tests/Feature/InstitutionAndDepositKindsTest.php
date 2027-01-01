<?php

namespace Tests\Feature;

use App\Admin\Resources\DepositProductResource;
use App\Admin\ResourceRegistry;
use App\Enums\BankKind;
use App\Enums\DepositKind;
use App\Models\Bank;
use App\Models\DepositProduct;
use App\Models\DepositRate;
use App\Services\Deposits\Income;
use App\Services\Exchange\DataExchange;
use App\Services\Exchange\ImportOptions;
use App\Support\Market;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** A200–A207 · Типы финансовых организаций и их возможности; виды вкладов, выплата процентов, досрочное изъятие. */
class InstitutionAndDepositKindsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
    }

    private function deposit(string $bank, array $attrs, float $rate): DepositProduct
    {
        $p = DepositProduct::create($attrs + ['bank_id' => Bank::where('code', $bank)->value('id'), 'slug' => $attrs['name'].'-'.$bank, 'type' => 'term', 'currencies' => ['KZT']]);
        DepositRate::create(['deposit_product_id' => $p->id, 'currency' => 'KZT', 'rate' => $rate, 'valid_from' => today()]);

        return $p;
    }

    public function test_bank_kinds_and_features(): void
    {
        $otbasy = Bank::where('code', 'OTBASY')->sole();
        $this->assertSame(BankKind::Housing, $otbasy->kind);
        $this->assertTrue($otbasy->is_state);
        $this->assertFalse($otbasy->hasFeature('cards'));
        $this->assertTrue($otbasy->hasFeature('mortgage'));
        $this->assertTrue(Bank::where('code', 'HSBK')->sole()->hasFeature('cards')); // универсальный — всё

        $this->get('/banks?kind=housing')->assertOk()->assertViewHas('scores', fn ($s) => $s->count() === 1 && $s->first()->bank->code === 'OTBASY');
        $this->get('/banks?can[]=cards')->assertOk()->assertViewHas('scores', fn ($s) => $s->isNotEmpty() && ! $s->contains(fn ($x) => $x->bank->code === 'OTBASY'));
        $this->get('/banks/'.$otbasy->slug)->assertOk()->assertSee('Жилищный / ипотечный')->assertSee('государственный');
    }

    public function test_special_deposits_are_separated_in_catalog_and_market(): void
    {
        $this->deposit('HSBK', ['name' => 'Обычный'], 15);
        $edu = $this->deposit('BCC', ['name' => 'Образовательный', 'kind' => 'education', 'state_support' => 'премия до 7%'], 20);

        $this->get('/deposits')->assertOk()
            ->assertViewHas('offers', fn ($o) => $o->count() === 1 && $o->first()->product->name === 'Обычный')
            ->assertViewHas('kindCounts', fn ($k) => $k === ['standard' => 1, 'education' => 1])
            ->assertSee('Образовательные');
        $this->get('/deposits?kind=education')->assertOk()->assertViewHas('offers', fn ($o) => $o->count() === 1 && $o->first()->product->is($edu))->assertSee('господдержка');
        $this->get('/deposits?kind=all')->assertViewHas('offers', fn ($o) => $o->count() === 2);

        // лучшая ставка рынка и рейтинг — по обычным вкладам
        $this->assertSame(15.0, (float) app(Market::class)->rates()->first()->rate);
        $this->assertCount(2, app(Market::class)->allRates());

        $this->get('/deposits/'.$edu->slug)->assertOk()->assertSee('Образовательный')->assertSee('премия до 7%');
    }

    public function test_interest_and_early_withdrawal_filters_and_card(): void
    {
        $daily = $this->deposit('HCB', ['name' => 'Ежедневный', 'interest_period' => 'daily', 'interest_to' => 'deposit', 'early_withdrawal' => 'reduced_rate', 'early_rate' => 1], 16);
        $halyk = $this->deposit('HSBK', ['name' => 'Штрафной', 'type' => 'savings', 'interest_period' => 'end', 'interest_to' => 'account',
            'early_withdrawal' => 'penalty', 'penalty_days' => 30, 'penalty_fee' => 0.5], 17);

        $this->get('/deposits?interest=daily')->assertViewHas('offers', fn ($o) => $o->count() === 1 && $o->first()->product->is($daily));
        $this->get('/deposits?cap=1')->assertViewHas('offers', fn ($o) => $o->count() === 1 && $o->first()->product->is($daily));
        $this->get('/deposits?nopenalty=1')->assertViewHas('offers', fn ($o) => $o->count() === 1 && $o->first()->product->is($daily));

        $this->assertSame('если забрать раньше 30 дней — банк удержит комиссию 0,5% от суммы', $halyk->earlyLabel());
        $this->assertSame('ежедневно на вклад', $daily->interestLabel());
        $this->get('/deposits/'.$halyk->slug)->assertOk()->assertSee('банк удержит комиссию')->assertSee('В конце срока на счёт или карту');
        $this->get('/deposits')->assertSee('штраф за досрочное')->assertSee('ежедневно на вклад'); // A618: порядок процентов — в раскрытой строке

        $this->get('/deposits/compare?ids='.$daily->id.','.$halyk->id)->assertOk()->assertSee('Досрочное изъятие')->assertSee('пересчитают по ставке 1,00%');
    }

    public function test_income_follows_interest_period(): void
    {
        $monthly = Income::calc(1_000_000, 12, 12);
        $this->assertGreaterThan($monthly, Income::calc(1_000_000, 12, 12, period: 'daily'));
        $this->assertEqualsWithDelta(120_000, Income::calc(1_000_000, 12, 12, period: 'end'), 0.01);
        $this->assertEqualsWithDelta(120_000, Income::calc(1_000_000, 12, 12, capitalize: false), 0.01);
    }

    public function test_exchange_roundtrip_and_legacy_capitalization(): void
    {
        $ex = app(DataExchange::class);
        $bundle = ['banks' => [
            ['country' => 'KZ', 'code' => 'ZAMAN', 'name' => 'Заман-Банк', 'kind' => 'исламский', 'features' => 'вклады|карты'],
            ['country' => 'KZ', 'code' => 'BCC', 'products' => [
                ['name' => 'ПДС-тест', 'type' => 'term', 'kind' => 'ПДС', 'state_support' => 'софинансирование', 'insured' => 'нет', 'capitalization' => 'monthly',
                    'early_withdrawal' => 'penalty', 'penalty_days' => 90, 'penalty_fee' => 1],
                ['name' => 'Выплатной', 'type' => 'term', 'capitalization' => 'none'],
            ]],
        ]];
        $r = $ex->import($ex->parse(json_encode($bundle), 'json'), new ImportOptions)->toArray();
        $this->assertSame(0, $r['totals']['error'], json_encode($r, JSON_UNESCAPED_UNICODE));

        $zaman = Bank::where('code', 'ZAMAN')->sole();
        $this->assertSame(BankKind::Islamic, $zaman->kind);
        $this->assertSame(['deposits', 'cards'], $zaman->features);
        $pds = DepositProduct::where('name', 'ПДС-тест')->sole();
        $this->assertSame(DepositKind::LongTerm, $pds->kind);
        $this->assertFalse($pds->insured);
        $this->assertSame(['monthly', 'deposit', 90], [$pds->interest_period, $pds->interest_to, $pds->penalty_days]);
        $this->assertSame('account', DepositProduct::where('name', 'Выплатной')->value('interest_to'));

        $out = $ex->export(['deposit_products', 'banks'], ['bank' => ['BCC', 'ZAMAN']]);
        $row = collect($out['deposit_products'])->firstWhere('name', 'ПДС-тест');
        $this->assertSame('long_term', $row['kind']);
        $this->assertArrayNotHasKey('capitalization', $row);
        $this->assertSame(['deposits', 'cards'], collect($out['banks'])->firstWhere('code', 'ZAMAN')['features']);

        $bad = $ex->import($ex->parse(json_encode(['banks' => [['country' => 'KZ', 'code' => 'X1', 'name' => 'X', 'features' => 'телепорт']]]), 'json'), new ImportOptions)->toArray();
        $this->assertStringContainsString('телепорт', json_encode($bad, JSON_UNESCAPED_UNICODE));
    }

    public function test_admin_forms_presets_and_filters(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/banks/create')->assertOk()->assertSee('Тип организации')->assertSee('Что можно сделать')
            ->assertSee('Отбасы банк')->assertSee('Институт развития');
        $this->actingAs($admin)->get('/admin/deposits/create')->assertOk()->assertSee('Шаблон условий')->assertSee('Образовательный с господдержкой')
            ->assertSee('Если забрать досрочно');
        $this->actingAs($admin)->get('/admin/banks?kind=housing')->assertOk()->assertSee('Otbasy');

        // каждый шаблон проходит проверку формы вклада
        $res = app(ResourceRegistry::class)->get('deposits');
        $bank = Bank::where('code', 'BCC')->value('id');
        foreach (DepositProductResource::templates() as $key => $t) {
            $data = ['bank_id' => $bank, 'name' => 'Тест '.$key, 'type' => 'term'] + array_map(fn ($v) => is_bool($v) ? (int) $v : $v, $t['values']);
            $v = \Illuminate\Support\Facades\Validator::make($data, $res->rules(null));
            $this->assertFalse($v->fails(), $key.': '.json_encode($v->errors()->all(), JSON_UNESCAPED_UNICODE));
        }
    }

    public function test_migration_moves_old_capitalization(): void
    {
        $this->assertFalse(Schema::hasColumn('deposit_products', 'capitalization'));
        $m = include database_path('migrations/2026_11_29_020000_add_bank_kinds_and_deposit_terms.php');
        $m->down();
        $this->assertTrue(Schema::hasColumn('deposit_products', 'capitalization'));
        $id = DB::table('deposit_products')->insertGetId(['bank_id' => Bank::where('code', 'OTBASY')->value('id'), 'slug' => 'x', 'name' => 'x', 'type' => 'term', 'capitalization' => 'end', 'created_at' => now(), 'updated_at' => now()]);
        $m->up();
        $row = DB::table('deposit_products')->find($id);
        $this->assertSame(['end', 'deposit', 'housing'], [$row->interest_period, $row->interest_to, $row->kind]);
    }
}
