<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Country;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A392–A395 · Телефон: иконки вместо подписей, стили телефона подключены, иконка не берёт чужой $c. */
class MobileLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    public function test_login_in_header_is_an_icon_with_label_for_screen_readers(): void
    {
        $this->get('/banks')->assertOk()
            ->assertSee('class="btn btn-ghost act-icon" title="Войти" aria-label="Войти"', false)
            ->assertSee('<span class="lbl">Войти</span>', false);
    }

    public function test_bank_actions_hide_labels_on_phone_but_keep_names(): void
    {
        $kz = Country::where('code', 'KZ')->firstOrFail();
        Bank::create(['country_id' => $kz->id, 'code' => 'TST', 'name' => 'Тест Банк', 'slug' => 'test-bank', 'status' => 'active', 'website' => 'https://bank.example.com']);

        $this->get('/banks/test-bank')->assertOk()
            ->assertSee('class="act-row', false)
            ->assertSee('class="btn btn-primary act-main"', false)
            ->assertSee('aria-label="Оставить отзыв"', false)
            ->assertSee('aria-label="Сайт банка"', false)
            ->assertSee('aria-label="Сравнить"', false);
    }

    public function test_phone_styles_are_bundled_after_utilities(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString("@import './mobile.css';", $css);
        $mobile = file_get_contents(resource_path('css/mobile.css'));
        $this->assertStringNotContainsString('@layer', preg_replace('#/\*.*?\*/#s', '', $mobile), 'без слоя — иначе p-6 и text-4xl перебьют правила телефона');
        $this->assertStringContainsString('.act-row .lbl { display: none; }', $mobile);
    }

    public function test_icon_ignores_object_leaking_as_c(): void
    {
        $html = view('partials.icon', ['i' => 'menu', 'c' => Country::where('code', 'KZ')->first()])->render();
        $this->assertStringContainsString('class="w-5 h-5"', $html);
        $this->assertStringContainsString('class="w-4 h-4"', view('partials.icon', ['i' => 'menu', 'c' => 'w-4 h-4'])->render());
    }
}
