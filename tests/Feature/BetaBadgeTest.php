<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A140 · Плашка «beta» у логотипа: включается и редактируется в админке → Сайт → Основное. */
class BetaBadgeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    /** A610 · по умолчанию выключена; включённая — с подсказкой. */
    public function test_badge_is_off_by_default_and_shows_tooltip_when_enabled(): void
    {
        $this->get('/')->assertOk()->assertDontSee('class="beta-badge"', false);

        app(Settings::class)->set(['beta.enabled' => true]);
        $this->get('/')->assertOk()
            ->assertSee('class="beta-badge"', false)
            ->assertSee('Портал в разработке')
            ->assertSee('Данные собираются автоматически');
    }

    public function test_admin_can_edit_and_disable_badge(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $base = ['site_name' => 'TSOY.IN', 'founded_year' => 2020, 'theme_default' => 'light'];

        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('Плашка beta');

        $this->actingAs($admin)->put('/admin/settings', $base + ['beta_enabled' => 1, 'beta_label' => 'альфа', 'beta_text' => 'Цены <b>собраны</b> роботом'])->assertRedirect();
        app()->forgetInstance(Settings::class);
        $this->get('/')->assertSee('альфа')->assertSee('Цены &lt;b&gt;собраны&lt;/b&gt; роботом', false);

        $this->actingAs($admin)->put('/admin/settings', $base + ['beta_enabled' => 0, 'beta_label' => '', 'beta_text' => ''])->assertRedirect();
        app()->forgetInstance(Settings::class);
        $this->assertSame('beta', settings('beta.label'));
        $this->assertSame(Settings::defaults()['beta.text'], settings('beta.text'));
        $this->get('/')->assertOk()->assertDontSee('class="beta-badge"', false);
    }
}
