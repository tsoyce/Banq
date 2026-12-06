<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\MacroRate;
use App\Models\Widget;
use App\Services\Macro\MacroIndicators;
use App\Services\Macro\Providers\CbrMacroProvider;
use App\Services\Macro\Providers\NbrkMacroProvider;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A310–A316 · Ключевая ставка и инфляция: разбор сайтов ЦБ, история, плитка вместо второго курса, виджет, лента, админка. */
class MacroIndicatorsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Carbon::setTestNow(Carbon::parse('2026-12-05 12:00', 'Asia/Almaty'));
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function fixture(string $name): string
    {
        return file_get_contents(base_path('tests/fixtures/'.$name));
    }

    private function kz(): Country
    {
        return Country::query()->where('code', 'KZ')->firstOrFail();
    }

    private function fakeNbrk(): void
    {
        Http::fake([
            'nationalbank.kz/ru/news/*' => Http::response($this->fixture('nbrk-schedule.html')),
            'nationalbank.kz/ru' => Http::response($this->fixture('nbrk-home.html')),
        ]);
    }

    public function test_cbr_pages_are_parsed_into_change_points(): void
    {
        $key = CbrMacroProvider::parseKeyRate($this->fixture('cbr-keyrate.html'));
        // дни подряд с той же ставкой сжимаются в даты смены
        $this->assertSame([['2026-06-06', 14.5], ['2026-06-09', 14.25], ['2026-07-27', 14.0]], array_map(fn ($p) => [$p['date'], $p['value']], $key));

        $infl = collect(CbrMacroProvider::parseInflation($this->fixture('cbr-infl.html')));
        $this->assertSame(6.87, $infl->firstWhere('date', '2026-10-01')['value']);
        $this->assertTrue($infl->firstWhere('date', '2026-10-01')['monthly']);
        $this->assertSame(4.0, $infl->firstWhere('indicator', 'inflation_target')['value']);
    }

    public function test_nbrk_home_and_schedule_are_parsed(): void
    {
        $home = collect(NbrkMacroProvider::parseHome($this->fixture('nbrk-home.html')))->pluck('value', 'indicator')->all();
        $this->assertSame(['inflation_target' => 5.0, 'inflation' => 9.2, 'key_rate' => 15.75], $home); // TONIA — мимо

        $sch = NbrkMacroProvider::parseSchedule($this->fixture('nbrk-schedule.html'), now());
        $this->assertSame('2026-01-26', $sch[0]['date']);
        $this->assertSame(18.0, $sch[0]['value']);
        $this->assertSame('2026-12-07', end($sch)['date']);
    }

    public function test_sync_keeps_history_and_board_shows_change(): void
    {
        $this->fakeNbrk();
        $m = app(MacroIndicators::class);

        $this->assertSame(7, $m->sync($this->kz())); // 5 дат ставки + инфляция + цель
        $this->assertSame(0, $m->sync($this->kz()));  // повтор не плодит строк
        $this->assertSame(7, MacroRate::query()->count());

        $b = app(MacroIndicators::class)->board($this->kz());
        $rate = $b['items']['key_rate'];
        $this->assertSame('НБРК', $b['source']);
        $this->assertSame('Базовая ставка', $rate['label']);
        $this->assertSame(15.75, $rate['value']);
        $this->assertSame(-0.5, $rate['delta']);
        $this->assertSame('2026-10-27', $rate['date']->toDateString()); // действует с 27 октября
        $this->assertSame('2026-12-07', $rate['next']['date']->toDateString()); // объявлено на будущее — не текущее
        $this->assertSame(9.2, $b['items']['inflation']['value']);

        // источник без дат: новое значение инфляции — новая строка, старая остаётся
        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00', 'Asia/Almaty'));
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['nationalbank.kz/ru' => Http::response(str_replace('9.2%', '9.0%', $this->fixture('nbrk-home.html'))), 'nationalbank.kz/*' => Http::response('', 500)]);
        $this->assertSame(1, app(MacroIndicators::class)->sync($this->kz()));
        $infl = app(MacroIndicators::class)->board($this->kz())['items']['inflation'];
        $this->assertSame(9.0, $infl['value']);
        $this->assertSame(-0.2, $infl['delta']);
    }

    public function test_pulse_shows_rate_and_inflation_instead_of_second_fx(): void
    {
        (new \Database\Seeders\BankSeeder)->run();
        $m = app(MacroIndicators::class);
        $m->put($this->kz(), 'key_rate', 16.25, '2026-09-07');
        $m->put($this->kz(), 'key_rate', 15.75, '2026-10-27');
        $m->put($this->kz(), 'inflation', 9.2, '2026-11-01', true);

        $html = $this->get('/')->assertOk()->assertSee('macro-pulse', false)->assertSee('aria-label="Ставка и инфляция"', false)
            ->assertSee('Базовая ставка')->assertSee('15,75')->assertSee('с 27 октября 2026')->getContent();
        $this->assertStringContainsString('fxPulse(2, 5)', $html);
        $this->assertStringNotContainsString('fx-pulse-all', $html); // курса во второй плитке нет

        // в админке выбран курс — плитка как раньше
        Widget::create(['area' => 'home_top', 'type' => 'pulse', 'settings' => ['second' => 'fx'], 'sort' => 1, 'is_active' => true]);
        app(\App\Widgets\WidgetRegistry::class)->flush();
        $this->get('/')->assertOk()->assertDontSee('macro-pulse', false);
    }

    public function test_country_without_data_falls_back_to_currency_tile(): void
    {
        (new \Database\Seeders\BankSeeder)->run();
        $this->get('/')->assertOk()->assertDontSee('macro-pulse', false);
    }

    public function test_macro_widget_and_ticker(): void
    {
        $m = app(MacroIndicators::class);
        $m->put($this->kz(), 'key_rate', 15.75, '2026-10-27');
        $m->put($this->kz(), 'inflation', 9.2, '2026-11-01', true);
        $m->put($this->kz(), 'inflation_target', 5, '2026-11-01', true);
        Widget::create(['area' => 'home_aside', 'type' => 'macro', 'title' => null, 'settings' => [], 'sort' => 1, 'is_active' => true]);
        app(Settings::class)->set(['ticker.sources' => ['macro']]);

        $this->get('/')->assertOk()
            ->assertSee('macro-card', false)->assertSee('Цель по инфляции')
            ->assertSee('ticker-tag', false)->assertSee('Базовая ставка')->assertSee('15,75%');
        $this->assertStringNotContainsString('15,75%</b>\n                                                            <span class="ticker-delta', $this->get('/')->getContent());
    }

    public function test_admin_manual_entry_and_delete(): void
    {
        $admin = $this->admin();
        $kz = $this->kz();
        $this->actingAs($admin)->get('/admin/macro')->assertOk()->assertSee('Ставка и инфляция')->assertSee('Базовая ставка');

        $this->actingAs($admin)->post(route('admin.macro.store', $kz), ['indicator' => 'inflation', 'value' => '9,4', 'date' => '2026-11-15'])->assertRedirect();
        $row = MacroRate::query()->firstOrFail();
        $this->assertSame('2026-11-01', $row->date->toDateString()); // инфляция — за месяц
        $this->assertSame(9.4, $row->value);
        $this->assertSame('manual', $row->source);

        $this->actingAs($admin)->delete(route('admin.macro.destroy', $row))->assertRedirect();
        $this->assertSame(0, MacroRate::query()->count());
    }
}
