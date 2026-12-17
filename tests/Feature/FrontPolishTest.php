<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A510–A527 · Полировка витрины: сетки на телефоне, блоки без JS, смена темы, переходы, пустые состояния. */
class FrontPolishTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    public function test_polish_styles_are_bundled_before_phone_styles(): void
    {
        $app = file_get_contents(resource_path('css/app.css'));
        $this->assertLessThan(strpos($app, "@import './mobile.css';"), strpos($app, "@import './polish.css';"));

        $css = file_get_contents(resource_path('css/polish.css'));
        $this->assertStringContainsString('.grid { grid-template-columns: minmax(0, 1fr); }', $css); // A510
        $this->assertStringContainsString('@view-transition { navigation: auto; }', $css); // A513
        $this->assertStringContainsString('navigation: none', $css); // A513 · меньше движения — без переходов
        $this->assertStringContainsString('fieldset { min-width: 0; }', $css); // A527
    }

    public function test_blocks_hide_before_reveal_only_with_script(): void
    {
        $this->assertStringContainsString('.js [data-reveal] { opacity: 0;', file_get_contents(resource_path('css/app.css')));
        $this->get('/')->assertOk()
            ->assertSee("classList.add('js')", false)
            ->assertSee("classList.remove('js')", false); // скрипт не ожил — блоки показываются
    }

    public function test_theme_toggle_names_the_target_theme_and_passes_event(): void
    {
        $this->get('/banks')->assertOk()
            ->assertSee('$store.theme.toggle($event)', false)
            ->assertSee('Светлая тема', false);
    }

    public function test_empty_sections_have_no_zero_filters_or_invitation_slop(): void
    {
        $this->get('/ratings')->assertOk()->assertDontSee('может стать первым');
        $this->get('/reviews')->assertOk()->assertDontSee('Все проверены модератором')->assertDontSee('aria-label="Оценка"', false);
        $this->get('/perks')->assertOk()->assertDontSee('aria-label="Виды плюшек"', false);
    }

    public function test_glass_is_one_material(): void
    {
        // A545 · одно размытие и одна кромка у стекла на фирменных поверхностях
        $css = file_get_contents(resource_path('css/polish.css'));
        $this->assertStringContainsString('--glass-fx: blur(16px) saturate(1.4);', $css);
        $this->assertMatchesRegularExpression('/\.rating-banner \.rating-glass[^{]*\{\s*backdrop-filter: var\(--glass-fx\)/', $css);
    }
}

