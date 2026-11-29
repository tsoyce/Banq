<?php

namespace Tests\Feature;

use App\Admin\ResourceRegistry;
use App\Models\Country;
use App\Models\PaymentSystem;
use App\Support\Reference\CountryCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** A180–A181 · «Заполнить из справочника» в формах админки: страны, платёжные системы, уровни карт. */
class AdminAutofillTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    /** Значения справочника в виде формы → данные запроса (regulator[short] → regulator.short). */
    private function formData(array $values): array
    {
        $data = [];
        foreach ($values as $name => $v) {
            data_set($data, str_replace(['[', ']'], ['.', ''], $name), $v);
        }

        return $data;
    }

    public function test_country_form_offers_catalog_and_marks_existing(): void
    {
        $page = $this->actingAs($this->admin())->get('/admin/countries/create')->assertOk()
            ->assertSee('Выбрать страну из справочника')->assertSee('presetFill', false);

        $payload = app(ResourceRegistry::class)->get('countries')->presetPayload();
        $items = collect($payload['items'])->keyBy('key');
        $this->assertTrue($items['KZ']['taken'], 'Казахстан уже есть в базе');
        $this->assertFalse($items['UZ']['taken']);
        $uz = $items['UZ']['values'];
        $this->assertSame('Узбекистан', $uz['name']);
        $this->assertSame('UZS', $uz['currency']);
        $this->assertSame('Asia/Tashkent', $uz['timezone']);
        $this->assertSame('+998', $uz['phone_code']);
        $this->assertSame('ЦБ РУз', $uz['central_bank[short]']);
        $this->assertSame("UZS\nUSD\nEUR\nRUB", $uz['currencies']);
        $this->assertArrayHasKey('deposit_guarantee[limits][term]', $uz, 'лимиты прошлой страны очищаются');
        $this->assertNull($uz['deposit_guarantee[limits][term]']);
        $this->assertStringContainsString('germany', $items['DE']['search']);
    }

    public function test_every_catalog_country_passes_form_validation_and_saves(): void
    {
        $resource = app(ResourceRegistry::class)->get('countries');
        foreach ($resource->presetPayload()['items'] as $it) {
            if ($it['taken']) {
                continue; // уже в базе — уникальность кода сработает, так и задумано
            }
            $v = Validator::make($this->formData($it['values']), $resource->rules(null));
            $this->assertFalse($v->fails(), $it['key'].': '.implode(' ', $v->errors()->all()));
        }

        $uz = collect($resource->presetPayload()['items'])->firstWhere('key', 'UZ');
        $this->actingAs($this->admin())->post('/admin/countries', $this->formData($uz['values']) + ['is_active' => 1, 'sort' => 20])->assertRedirect();
        $c = Country::where('code', 'UZ')->firstOrFail();
        $this->assertSame('в Узбекистане', $c->name_locative);
        $this->assertSame('cbu.uz', parse_url($c->central_bank['url'], PHP_URL_HOST));
        $this->assertSame(['UZS', 'USD', 'EUR', 'RUB'], $c->currencies);
        $this->assertCount(count(CountryCatalog::all()), $resource->presetPayload()['items']);
    }

    public function test_payment_system_and_tier_catalogs(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/payment-systems/create')->assertOk()->assertSee('Выбрать систему из справочника');

        $ps = app(ResourceRegistry::class)->get('payment-systems');
        $items = collect($ps->presetPayload()['items'])->keyBy('key');
        $this->assertTrue($items['VISA']['taken']);
        $this->assertFalse($items['RUPAY']['taken']);
        foreach ($items->reject(fn ($it) => $it['taken']) as $it) {
            $v = Validator::make($this->formData($it['values']), $ps->rules(null));
            $this->assertFalse($v->fails(), $it['key'].': '.implode(' ', $v->errors()->all()));
        }

        $tiers = app(ResourceRegistry::class)->get('card-tiers');
        $this->actingAs($admin)->get('/admin/card-tiers/create')->assertOk()->assertSee('Выбрать уровень из справочника');
        $visa = PaymentSystem::where('code', 'VISA')->firstOrFail();
        $list = collect($tiers->presetPayload()['items'])->keyBy('key');
        $legend = $list->firstWhere('label', 'Mastercard World Legend');
        $this->assertNotNull($legend);
        $this->assertTrue($legend['taken']); // A220: полная линейка Mastercard уже в базе
        $this->assertTrue($list[$visa->id.'/gold']['taken']);
        $this->assertSame((string) $visa->id, (string) $list[$visa->id.'/infinite_privilege']['values']['payment_system_id']);
        $v = Validator::make($this->formData($legend['values']), $tiers->rules(null));
        $this->assertFalse($v->fails(), implode(' ', $v->errors()->all()));
    }

    /** A187 · Адреса — русской транслитерацией. */
    public function test_slugs_use_russian_transliteration(): void
    {
        $this->assertSame('halyq-bank', slug('Халық Банк'));
        $this->assertSame('zhyoltyy_schit', slug('Жёлтый щит', '_'));
        $kz = Country::where('code', 'KZ')->firstOrFail();
        $bank = \App\Models\Bank::create(['country_id' => $kz->id, 'code' => 'XB', 'name' => 'Хоум Банк']);
        $this->assertSame('houm-bank', $bank->slug);
    }

    /** A188–A190 · Предпросмотр адреса, подсказки при вводе, страна из плашки админки по умолчанию. */
    public function test_slug_preview_suggestions_and_country_defaults(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/countries/create')->assertOk()
            ->assertSee('f-currency-list', false)->assertSee('<option value="KZT">Казахстанский тенге</option>', false)
            ->assertSee('<option value="Asia/Almaty">', false);
        $this->actingAs($admin)->get('/admin/news-sources/create')->assertOk()->assertSee('<option value="kk">казахский</option>', false);

        $ru = Country::firstOrCreate(['code' => 'RU'], ['name' => 'Россия', 'currency' => 'RUB']);
        $page = $this->actingAs($admin)->withSession([\App\Support\AdminScope::SESSION => $ru->id])->get('/admin/banks/create')->assertOk();
        $page->assertSee('slugPreview', false);
        $this->assertMatchesRegularExpression('/<option value="'.$ru->id.'"\s+selected/', $page->getContent());
        $this->actingAs($admin)->withSession([\App\Support\AdminScope::SESSION => $ru->id])->get('/admin/deposits/create')->assertOk()->assertSee('RUB');
    }
}
