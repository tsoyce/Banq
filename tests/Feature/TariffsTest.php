<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Card;
use App\Models\DataChange;
use App\Models\DepositProduct;
use App\Models\DepositRate;
use App\Models\ServicePackage;
use App\Models\User;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A330–A332 · Тарифы таблицей, журнал правок тарифов, оболочка админки. */
class TariffsTest extends TestCase
{
    use RefreshDatabase;

    private Bank $bcc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
        $this->bcc = Bank::where('code', 'BCC')->firstOrFail();
    }

    private function card(array $a = []): Card
    {
        return Card::create($a + ['bank_id' => $this->bcc->id, 'kind' => 'debit', 'name' => 'Ирбис', 'slug' => 'bcc-irbis', 'annual_fee' => 12000]);
    }

    public function test_pages_render_groups_and_menu(): void
    {
        $admin = $this->admin();
        $this->card();
        $this->actingAs($admin)->get('/admin/tariffs')->assertRedirect('/admin/tariffs/cards');
        $this->actingAs($admin)->get('/admin/tariffs/cards')->assertOk()
            ->assertSee('Тарифы')->assertSee('Обслуживание')->assertSee('Кэшбэк и остаток')
            ->assertSee('admin-group-items', false)->assertSee('/admin/tariffs', false);
        foreach (['packages', 'deposits', 'loans'] as $k) {
            $this->actingAs($admin)->get("/admin/tariffs/{$k}")->assertOk();
        }
        $this->actingAs($admin)->get('/admin/tariffs/posts')->assertNotFound();
        $editor = User::factory()->create(['role' => 'editor']);
        $this->actingAs($editor)->get('/admin/tariffs/cards')->assertOk();
        $this->actingAs(User::factory()->create())->get('/admin/tariffs/cards')->assertForbidden();
    }

    public function test_grid_save_logs_changes_and_marks_cells(): void
    {
        $admin = $this->admin();
        $card = $this->card();

        // проверка без записи — журнал пуст
        $this->actingAs($admin)->postJson('/admin/exchange/grid/cards', ['rows' => [['_id' => $card->id, 'annual_fee' => '15000']], 'dry_run' => true])->assertOk();
        $this->assertSame(0, DataChange::count());

        $this->actingAs($admin)->postJson('/admin/exchange/grid/cards', ['rows' => [['_id' => $card->id, 'bank' => 'BCC', 'name' => 'Ирбис', 'annual_fee' => '15 000', 'cashback_max' => '5']]])
            ->assertOk()->assertJsonPath('totals.updated', 1);
        $this->assertEquals(15000, $card->fresh()->annual_fee);

        $log = DataChange::where('field', 'annual_fee')->firstOrFail();
        $this->assertSame(['cards', $card->id, 'grid', $admin->id], [$log->entity, $log->record_id, $log->source, $log->user_id]);
        $this->assertEquals([12000, 15000], [$log->old_value, $log->new_value]);
        $this->assertSame(0, DataChange::where('field', 'name')->count()); // неизменённое поле не пишется

        $rows = $this->actingAs($admin)->getJson('/admin/tariffs/cards/rows')->assertOk()->json();
        $this->assertSame($card->id, $rows['rows'][0]['_id']);
        $this->assertArrayHasKey('annual_fee', $rows['marks'][$card->id]);
        $this->assertArrayHasKey('cashback_max', $rows['marks'][$card->id]);

        $hist = $this->actingAs($admin)->getJson("/admin/tariffs/cards/history/{$card->id}")->assertOk()->json('changes');
        $this->assertContains('В год', array_column($hist, 'label'));
        $this->assertSame('таблица', $hist[0]['source']);
        $this->assertSame($admin->name, $hist[0]['who']);
    }

    public function test_form_edit_is_logged_and_other_entities_are_not(): void
    {
        $admin = $this->admin();
        $p = ServicePackage::create(['bank_id' => $this->bcc->id, 'name' => 'Премиум', 'slug' => 'bcc-premium', 'segment' => 'premium', 'monthly_fee' => 5000]);
        $this->actingAs($admin)->put("/admin/packages/{$p->id}", ['bank_id' => $this->bcc->id, 'name' => 'Премиум', 'segment' => 'premium', 'slug' => 'bcc-premium', 'is_active' => 1, 'monthly_fee' => '7000'])
            ->assertRedirect();
        $log = DataChange::where('entity', 'service_packages')->sole();
        $this->assertSame(['monthly_fee', 'form'], [$log->field, $log->source]);

        $this->actingAs($admin)->postJson('/admin/exchange/grid/banks', ['rows' => [['_id' => $this->bcc->id, 'name' => 'Банк ЦентрКредит 2']]])->assertOk();
        $this->assertSame(0, DataChange::where('entity', 'banks')->count());
    }

    public function test_rate_change_keeps_chain_and_history(): void
    {
        $admin = $this->admin();
        $product = DepositProduct::create(['bank_id' => $this->bcc->id, 'name' => 'Срочный', 'slug' => 'bcc-term', 'type' => 'term']);
        $old = DepositRate::create(['deposit_product_id' => $product->id, 'currency' => 'KZT', 'term_months' => 12, 'rate' => 14.5, 'valid_from' => now()->subMonth()->toDateString(), 'source' => 'manual']);

        $this->actingAs($admin)->postJson('/admin/exchange/grid/deposit_rates', ['rows' => [['_id' => $old->id, 'product' => 'bcc-term', 'currency' => 'KZT', 'term_months' => '12', 'rate' => '15,2']]])
            ->assertOk()->assertJsonPath('totals.updated', 1);
        $new = DepositRate::whereNull('valid_to')->sole();
        $this->assertNotNull($old->fresh()->valid_to); // правило 5: старая закрыта, не перезаписана

        $data = $this->actingAs($admin)->getJson('/admin/tariffs/deposits/rows')->assertOk()->json();
        $this->assertSame('Срочный', $data['display']['product']['bcc-term']);
        $this->assertArrayHasKey('rate', $data['marks'][$new->id]);

        $hist = $this->actingAs($admin)->getJson("/admin/tariffs/deposits/history/{$new->id}")->assertOk()->json();
        $this->assertSame([15.2, 14.5], array_column($hist['chain'], 'rate'));
        $this->assertTrue($hist['chain'][0]['current']);
        $this->assertEquals([14.5, 15.2], [$hist['changes'][0]['old'], $hist['changes'][0]['new']]);
    }

    public function test_toast_replaces_status_card(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->withSession(['status' => 'Готово, сохранено'])->get('/admin/tariffs/cards')
            ->assertOk()->assertSee('class="toaster"', false)->assertSee('Готово, сохранено');
    }
}
