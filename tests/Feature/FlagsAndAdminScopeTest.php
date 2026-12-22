<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Country;
use App\Models\User;
use App\Support\AdminScope;
use App\Support\Flags;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** A46 · SVG-флаги стран и валют, свои флаги в админке, страна в плашке админки и страны сотрудника, «Экспорт / Импорт» без XLSX. */
class FlagsAndAdminScopeTest extends TestCase
{
    use RefreshDatabase;

    private Country $uz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
        $this->uz = Country::create(['code' => 'UZ', 'name' => 'Узбекистан', 'currency' => 'UZS', 'is_active' => true]);
        Bank::create(['country_id' => $this->uz->id, 'code' => 'NBU', 'slug' => 'nbu', 'name' => 'Национальный банк Узбекистана']);
    }

    protected function tearDown(): void
    {
        foreach (glob(public_path(Flags::DIR.'/zz-*')) ?: [] as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function kz(): Country
    {
        return Country::where('code', 'KZ')->firstOrFail();
    }

    public function test_library_resolves_country_and_currency_flags(): void
    {
        $this->assertFileExists(public_path('flags/4x3/kz.svg'));
        $this->assertFileExists(public_path('flags/1x1/eu.svg'));
        $this->assertSame('us', Flags::forCurrency('USD'));
        $this->assertSame('eu', Flags::forCurrency('EUR'));
        $this->assertSame('cn', Flags::forCurrency('cny'));
        $this->assertNull(Flags::forCurrency('XAU'));
        $this->assertStringEndsWith('/flags/1x1/kz.svg', Flags::url('KZ', '1x1'));
        $this->assertNull(Flags::url('../etc'));
        $this->assertSame('Казахстан', Flags::name('kz'));
        $this->assertStringContainsString('<img src=', $this->kz()->flagImg());
        $this->assertStringContainsString('flag-none', Flags::img('qq', fallback: true));
    }

    public function test_fx_card_and_country_switch_show_svg_flags(): void
    {
        $this->get('/')->assertOk()->assertSee('flags/1x1/kz.svg', false);
    }

    /** A405 · Переменные страницы ($currency вклада) не перебивают флаг: раньше на странице вклада все флаги были американскими. */
    public function test_page_variables_do_not_leak_into_flags(): void
    {
        $this->assertStringContainsString('flags/4x3/kz.svg', \Illuminate\Support\Facades\Blade::render('<x-flag code="kz" />', ['currency' => 'USD']));
        $html = view('partials.country-switch', ['currency' => 'USD', 'code' => 'us', 'round' => false])->render();
        $this->assertStringContainsString('flags/1x1/kz.svg', $html);
        $this->assertStringContainsString('flags/4x3/uz.svg', $html);
        $this->assertStringNotContainsString('flags/4x3/us.svg', $html);

        $p = \App\Models\DepositProduct::create(['bank_id' => Bank::where('code', 'NBU')->value('id'), 'slug' => 'nbu-usd', 'name' => 'Долларовый', 'type' => 'term', 'currencies' => ['USD']]);
        $this->get('/deposits/'.$p->slug)->assertOk()->assertSee('flags/4x3/uz.svg', false)->assertSee('flags/4x3/kz.svg', false);
    }

    public function test_admin_uploads_custom_flag_and_rejects_svg_with_script(): void
    {
        $admin = $this->admin();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 4 3"><rect width="4" height="3" fill="#0af"/></svg>';
        $this->actingAs($admin)->post('/admin/flags', ['code' => 'ZZ', 'name' => 'Свой регион', 'file' => UploadedFile::fake()->createWithContent('zz.svg', $svg)])
            ->assertRedirect();
        $this->assertSame('Свой регион', Flags::name('zz'));
        $this->assertStringContainsString('/uploads/flags/zz-', Flags::url('zz'));

        $bad = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>';
        $this->actingAs($admin)->from('/admin/flags')->post('/admin/flags', ['code' => 'zz-bad', 'file' => UploadedFile::fake()->createWithContent('bad.svg', $bad)])
            ->assertSessionHasErrors('file');
        $this->assertFalse(Flags::has('zz-bad'));

        $this->actingAs($admin)->get('/admin/flags')->assertOk()->assertSee('Свой регион')->assertSee('Казахстан');
        $this->actingAs($admin)->delete('/admin/flags/zz')->assertRedirect();
        $this->assertFalse(Flags::has('zz'));
    }

    public function test_country_filter_in_top_bar_narrows_lists(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/banks')->assertOk()->assertSee('Все страны')->assertSee('NBU')->assertSee('BCC');

        $this->actingAs($admin)->post('/admin/country', ['country' => $this->uz->id, '_back' => url('/admin/banks?country=1&page=2')])
            ->assertRedirect(url('/admin/banks'));
        $this->actingAs($admin)->get('/admin/banks')->assertOk()->assertSee('NBU')->assertDontSee('>BCC<', false);

        $this->actingAs($admin)->post('/admin/country', ['country' => ''])->assertRedirect(route('admin.dashboard'));
        $this->actingAs($admin)->get('/admin/banks')->assertSee('BCC');
    }

    public function test_staff_scoped_to_countries_cannot_see_or_save_foreign_data(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        $editor->forceFill(['admin_countries' => [$this->uz->id]])->save();
        $kzBank = Bank::where('code', 'BCC')->firstOrFail();

        $this->actingAs($editor)->get('/admin/banks')->assertOk()->assertSee('NBU')->assertDontSee('Все страны');
        $this->actingAs($editor)->get("/admin/banks/{$kzBank->id}/edit")->assertNotFound();
        $this->actingAs($editor)->get('/admin/countries')->assertOk()->assertSee('Узбекистан')->assertDontSee('Казахстана');

        $this->actingAs($editor)->post('/admin/banks', ['country_id' => $this->kz()->id, 'code' => 'XKZ', 'name' => 'Чужой банк', 'status' => 'active'])
            ->assertSessionHasErrors();
        $this->assertDatabaseMissing('banks', ['code' => 'XKZ']);

        // выгрузка «всех стран» у сотрудника — только его страна
        $this->actingAs($editor);
        $this->assertSame('UZ', app(AdminScope::class)->clampCode(null));
        $this->assertSame('UZ', app(AdminScope::class)->clampCode('KZ'));
    }

    public function test_admin_sets_staff_countries(): void
    {
        $admin = $this->admin();
        $editor = User::factory()->create(['role' => 'editor']);
        $this->actingAs($admin)->get("/admin/users/{$editor->id}/edit")->assertOk()->assertSee('Страны сотрудника');
        $this->actingAs($admin)->put("/admin/users/{$editor->id}", [
            'name' => $editor->name, 'email' => $editor->email, 'role' => 'editor', 'admin_countries' => [(string) $this->uz->id],
        ])->assertRedirect();
        $this->assertSame([$this->uz->id], $editor->fresh()->admin_countries);
    }

    public function test_export_labels_have_no_xlsx_and_offer_every_format(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/banks')->assertOk()->assertDontSee('Всё в XLSX')->assertSee('Экспорт')->assertSee('Импорт')->assertSee('YAML');
        $this->actingAs($admin)->get('/admin/exchange')->assertOk()->assertSee('Экспорт / Импорт');
        $this->actingAs($admin)->post('/admin/banks/bulk', ['action' => 'export', 'ids' => [Bank::first()->id], 'format' => 'yaml'])
            ->assertOk()->assertHeader('Content-Disposition');
    }

    /** A590 · Таблица, файл и сбор данных подчиняются странам сотрудника так же, как карточка записи. */
    public function test_scoped_staff_cannot_change_foreign_records_through_exchange(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        $editor->forceFill(['admin_countries' => [$this->uz->id]])->save();
        $kz = Bank::where('code', 'BCC')->firstOrFail();
        $uz = Bank::where('code', 'NBU')->firstOrFail();
        $row = fn (Bank $b, array $more = []) => $more + ['_id' => $b->id, 'code' => $b->code, 'name' => $b->name, 'country' => $b->country->code];
        $save = function (string $entity, array $rows) {
            $r = $this->postJson("/admin/exchange/grid/{$entity}", ['rows' => $rows])->assertOk();
            if ($r->json('totals.error')) { // отказ именно по стране, а не из-за другой ошибки в строке
                $this->assertStringContainsString('другой страны', $r->json('rows.0.message'));
            }

            return $r->json('totals.error');
        };
        $this->actingAs($editor);

        $this->assertSame(1, $save('banks', [$row($kz, ['name' => 'Взлом'])]));
        $this->assertSame(1, $save('banks', [$row($kz, ['_delete' => true])]));
        $this->assertSame(1, $save('banks', [$row($kz, ['country' => 'UZ'])]), 'чужой банк не увести к себе');
        $this->assertSame(1, $save('banks', [$row($uz, ['country' => 'KZ'])]), 'свой банк не отдать в чужую страну');
        $this->assertSame(1, $save('banks', [['code' => 'NEW', 'name' => 'Новый', 'country' => 'KZ']]));
        $this->assertSame(1, $save('countries', [['code' => 'XX', 'name' => 'Новая страна', 'currency' => 'XXX']]));
        $this->assertSame([$kz->name, 'KZ', 'UZ'], [$kz->fresh()->name, $kz->fresh()->country->code, $uz->fresh()->country->code]);
        $this->assertDatabaseMissing('banks', ['code' => 'NEW']);

        $product = \App\Models\DepositProduct::create(['bank_id' => $kz->id, 'slug' => 'bcc-x', 'name' => 'Вклад', 'type' => 'term', 'currencies' => ['KZT']]);
        $rate = $product->rates()->create(['currency' => 'KZT', 'term_months' => 12, 'rate' => 10, 'valid_from' => today()->subMonth()]);
        $this->assertSame(1, $save('deposit_products', [['_id' => $product->id, 'slug' => 'bcc-x', 'name' => 'Другой', 'bank' => 'BCC', 'country' => 'KZ', 'type' => 'term']]));
        $this->assertSame(1, $save('deposit_rates', [['product' => 'bcc-x', 'currency' => 'KZT', 'term_months' => 12, 'rate' => 1]]));
        $this->assertSame(1, $save('deposit_rates', [['_id' => $rate->id, '_delete' => true]]));
        $this->assertNull($rate->fresh()->valid_to);
        $this->assertSame(1, $product->rates()->count());

        $own = \App\Models\DepositProduct::create(['bank_id' => $uz->id, 'slug' => 'nbu-x', 'name' => 'Свой вклад', 'type' => 'term', 'currencies' => ['UZS']]);
        $this->assertSame(1, $save('deposit_products', [['_id' => $own->id, 'slug' => 'nbu-x', 'name' => 'Свой вклад', 'bank' => 'BCC', 'country' => 'KZ', 'type' => 'term']]), 'свой вклад не переставить в чужой банк');
        $this->assertSame($uz->id, $own->fresh()->bank_id);

        $this->assertSame(0, $save('banks', [$row($uz, ['name' => 'Своё имя'])]));
        $this->assertSame('Своё имя', $uz->fresh()->name);

        // файл: проверка и запись
        $json = json_encode(['banks' => [['code' => 'BCC', 'name' => 'Из файла', 'country' => 'KZ']]]);
        $html = $this->post('/admin/exchange/check', ['text' => $json, 'format' => 'json', 'mode' => 'upsert'])->assertOk()->assertSee('запись другой страны')->getContent();
        preg_match('/name="token" value="(\w{32})"/', $html, $m);
        $this->post('/admin/exchange/apply', ['token' => $m[1]])->assertRedirect();
        $this->assertSame($kz->name, $kz->fresh()->name);

        // без ограничений — можно
        $this->actingAs($this->admin());
        $this->assertSame(0, $save('banks', [$row($kz, ['name' => 'От администратора'])]));
        $this->assertSame('От администратора', $kz->fresh()->name);
    }

    /** A590 · Настройки всего сайта — только администратор: и по адресу, и в меню. */
    public function test_site_settings_are_for_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'editor']));
        $this->get('/admin/settings')->assertForbidden();
        $this->put('/admin/settings', ['site_name' => 'Чужое'])->assertForbidden();
        $this->get('/admin')->assertOk()->assertDontSee('href="'.route('admin.settings.edit').'"', false);
        $this->actingAs($this->admin())->get('/admin')->assertSee('href="'.route('admin.settings.edit').'"', false);

        $bad = '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>';
        $this->put('/admin/settings', ['site_name' => 'Сайт', 'founded_year' => 2020, 'theme_default' => 'light', 'logo' => UploadedFile::fake()->createWithContent('l.svg', $bad)])
            ->assertSessionHasErrors('logo');
    }
}
