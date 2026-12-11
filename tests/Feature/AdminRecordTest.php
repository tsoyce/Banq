<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Card;
use App\Models\DataChange;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A333–A334 · Список записей и карточка записи в новой оболочке админки. */
class AdminRecordTest extends TestCase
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

    public function test_list_has_strip_filters_and_row_links(): void
    {
        $card = Card::create(['bank_id' => $this->bcc->id, 'kind' => 'debit', 'name' => 'Ирбис', 'slug' => 'bcc-irbis']);
        $this->actingAs($this->admin())->get('/admin/cards?kind=debit')->assertOk()
            ->assertSee('stat-strip', false)
            ->assertSee('pill-select is-on', false)                 // заданный фильтр подсвечен
            ->assertSee('data-href="'.route('admin.resource.edit', ['cards', $card->id]).'"', false)
            ->assertSee('bulk-bar', false)
            ->assertSee('Добавить карту')                           // винительный падеж
            ->assertDontSee('Отметь строки');
    }

    public function test_record_card_has_sections_bar_and_changes(): void
    {
        $admin = $this->admin();
        $card = Card::create(['bank_id' => $this->bcc->id, 'kind' => 'debit', 'name' => 'Ирбис', 'slug' => 'bcc-irbis', 'annual_fee' => 12000]);
        $this->actingAs($admin)->put("/admin/cards/{$card->id}", ['bank_id' => $this->bcc->id, 'kind' => 'debit', 'audience' => 'personal', 'format' => 'both', 'name' => 'Ирбис', 'slug' => 'bcc-irbis', 'annual_fee' => '15000'])
            ->assertRedirect();
        $this->assertSame(1, DataChange::where('entity', 'cards')->where('field', 'annual_fee')->count());

        $this->actingAs($admin)->get("/admin/cards/{$card->id}/edit")->assertOk()
            ->assertSee('rec-nav', false)
            ->assertSee('rec-bar', false)
            ->assertSee('Правки')
            ->assertSee('12 000')->assertSee('15 000')
            ->assertSee('Ещё: ')                                    // редкие системы свёрнуты
            ->assertSee('form="rec-delete"', false);

        // банк — не тариф: правок нет, а сведения есть
        $this->actingAs($admin)->get("/admin/banks/{$this->bcc->id}/edit")->assertOk()
            ->assertSee('rec-info', false)->assertDontSee('Правки');
        $this->actingAs($admin)->get('/admin/cards/create')->assertOk()->assertSee('Новая запись')->assertDontSee('rec-info', false);
    }
}
