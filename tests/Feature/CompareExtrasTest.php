<?php

namespace Tests\Feature;

use App\Models\AuthorRating;
use App\Models\Bank;
use App\Models\Card;
use App\Models\Perk;
use App\Models\PerkLink;
use App\Models\ServicePackage;
use App\Services\Exchange\DataExchange;
use App\Services\Exchange\ImportOptions;
use App\Services\Import\DepositImporter;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A440–A441 · Сравнение любого вида: авторские рейтинги и плюшки строками, «Добавить» с поиском на месте. */
class CompareExtrasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
        app(DepositImporter::class)->import(base_path('tests/fixtures/deposits-matrix.xlsx'), 'deposits.xlsx', sheets: ['Лист2']);
        $ex = app(DataExchange::class);
        $ex->import($ex->parse(file_get_contents(base_path('tests/fixtures/cards-demo.json')), 'json'), ImportOptions::fromArray([]));
    }

    public function test_bank_compare_shows_author_ratings_with_criteria(): void
    {
        [$a, $b] = Bank::query()->active()->take(2)->get()->all();
        $r = AuthorRating::create(['title' => 'Цифра банков', 'slug' => 'digit-test', 'subject' => 'bank', 'scale' => 10, 'status' => 'published', 'published_at' => now()->subDay(),
            'criteria' => [['key' => 'app', 'label' => 'Приложение', 'weight' => 2], ['key' => 'web', 'label' => 'Интернет-банк', 'weight' => 1]]]);
        $r->entries()->create(['rateable_type' => 'bank', 'rateable_id' => $a->id, 'scores' => ['app' => 9, 'web' => 6], 'total' => 8]);
        $r->entries()->create(['rateable_type' => 'bank', 'rateable_id' => $b->id, 'scores' => ['app' => 5, 'web' => 7], 'total' => 5.7]);
        AuthorRating::create(['title' => 'Черновой рейтинг', 'slug' => 'draft-test', 'subject' => 'bank', 'status' => 'draft']);

        $html = $this->get('/compare/banks?ids='.$a->id.','.$b->id)->assertOk()
            ->assertSee('Авторские рейтинги')->assertSee('Цифра банков')->assertSee('8,0 из 10')->assertSee('5,7 из 10')
            ->assertSee('Приложение')->assertSee('Интернет-банк')->assertSee($r->url(), false)
            ->assertDontSee('Черновой рейтинг')->getContent();
        // лучший итог выделен
        $this->assertMatchesRegularExpression('/class="win[^"]*">\s*<span>8,0 из 10/u', $html);
    }

    public function test_no_author_group_without_scores(): void
    {
        $ids = Bank::query()->active()->take(2)->pluck('id')->join(',');
        $this->get('/compare/banks?ids='.$ids)->assertOk()->assertDontSee('Авторские рейтинги');
    }

    public function test_perks_rows_on_packages_and_cards(): void
    {
        $lounge = Perk::create(['kind' => 'lounge', 'name' => 'Lounge Тест', 'slug' => 'lounge-test', 'is_active' => true]);
        $ins = Perk::create(['kind' => 'insurance', 'name' => 'Страховка Тест', 'slug' => 'ins-test', 'is_active' => true]);
        [$c1, $c2] = Card::query()->active()->take(2)->get()->all();
        PerkLink::create(['perk_id' => $lounge->id, 'linkable_type' => 'card', 'linkable_id' => $c1->id, 'is_unlimited' => true]);
        PerkLink::create(['perk_id' => $ins->id, 'linkable_type' => 'card', 'linkable_id' => $c2->id, 'terms' => 'до 50 000 €']);

        $html = $this->get('/cards/compare?ids='.$c1->id.','.$c2->id)->assertOk()
            ->assertSee('colspan="4">Плюшки', false)->assertSee('Lounge Тест')->assertSee('безлимит')->assertSee('Страховка Тест')->assertSee('до 50 000 €')
            ->assertSee($lounge->url(), false)->getContent();
        // бизнес-залы раньше страховок — порядок видов Perk::KINDS
        $this->assertLessThan(strpos($html, 'Страховка Тест'), strpos($html, 'Lounge Тест'));

        $pkg = ServicePackage::firstOrFail();
        PerkLink::create(['perk_id' => $ins->id, 'linkable_type' => 'package', 'linkable_id' => $pkg->id, 'visits' => 4]);
        $other = ServicePackage::create(['bank_id' => $pkg->bank_id, 'name' => 'Пустой', 'slug' => 'empty-pkg', 'segment' => 'mass', 'is_active' => true]);
        $this->get('/compare/packages?ids='.$pkg->id.','.$other->id)->assertOk()->assertSee('Плюшки')->assertSee('Страховка Тест')->assertSee('4 прохода в год');
    }

    public function test_inactive_perk_is_hidden(): void
    {
        $p = Perk::create(['kind' => 'lounge', 'name' => 'Скрытая плюшка', 'slug' => 'hidden-perk', 'is_active' => false]);
        $c = Card::query()->active()->firstOrFail();
        PerkLink::create(['perk_id' => $p->id, 'linkable_type' => 'card', 'linkable_id' => $c->id]);
        $this->get('/cards/compare?ids='.$c->id)->assertOk()->assertDontSee('Скрытая плюшка')->assertDontSee('colspan="3">Плюшки', false);
    }

    public function test_pick_finds_by_name_or_bank_and_skips_chosen(): void
    {
        $bank = Bank::query()->active()->whereNotNull('short_name')->firstOrFail();
        $items = $this->getJson('/compare/banks/pick?q='.urlencode(mb_strtolower($bank->short_name)))->assertOk()->json('items');
        $this->assertContains($bank->id, array_column($items, 'id'));
        $this->assertSame(['id', 'code', 'color', 'name', 'title', 'sub'], array_keys($items[0]));

        $again = $this->getJson('/compare/banks/pick?q='.urlencode($bank->short_name).'&ids='.$bank->id)->json('items');
        $this->assertNotContains($bank->id, array_column($again, 'id'));

        // продукты ищутся и по банку
        $card = Card::query()->active()->with('bank')->firstOrFail();
        $byBank = $this->getJson('/compare/cards/pick?q='.urlencode($card->bank->code))->json('items');
        $this->assertContains($card->id, array_column($byBank, 'id'));

        $this->getJson('/compare/packages/pick')->assertOk()->assertJsonStructure(['items']);
        $this->getJson('/compare/insurance/pick')->assertNotFound();
    }

    public function test_add_button_opens_picker_on_every_compare_page(): void
    {
        $pkg = ServicePackage::firstOrFail();
        $this->get('/compare/packages?ids='.$pkg->id)->assertOk()->assertSee('comparePick(', false)->assertSee('/compare/packages/pick', false)->assertSee('Добавить пакет');
        $card = Card::query()->active()->firstOrFail();
        $this->get('/cards/compare?ids='.$card->id)->assertOk()->assertSee('/compare/cards/pick', false)->assertSee('Добавить карту');
        $ps = \App\Models\PaymentSystem::query()->active()->firstOrFail();
        $this->get('/compare/payment-systems?ids='.$ps->id)->assertOk()->assertSee('Добавить систему');
    }
}
