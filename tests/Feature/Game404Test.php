<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A320–A321 · Игра на странице 404: кнопка есть, скрипта до нажатия нет, файл игры лежит без сборки. */
class Game404Test extends TestCase
{
    use RefreshDatabase;

    public function test_404_has_play_button_and_loads_game_only_on_click(): void
    {
        $this->markInstalled();
        $html = $this->get('/net-takoj-stranicy-'.uniqid())->assertNotFound()->getContent();

        $this->assertStringContainsString('data-play', $html);
        $this->assertStringContainsString('data-game hidden', $html);
        $this->assertStringNotContainsString('<script src="/js/game404.js', $html);
        $this->assertStringNotContainsString('<canvas', $html);
        $this->assertMatchesRegularExpression('~/js/game404\.js\?v=\d+~', $html);
    }

    public function test_game_file_is_plain_and_light(): void
    {
        $path = public_path('js/game404.js');
        $this->assertFileExists($path);
        $this->assertLessThan(40 * 1024, filesize($path));
        $js = file_get_contents($path);
        $this->assertStringNotContainsString('import ', $js);
        $this->assertStringNotContainsString('http', $js);
        $this->assertStringContainsString('prefers-reduced-motion', $js);
        $this->assertStringContainsString('banq.game404.best', $js);
    }

    public function test_other_error_pages_have_no_game(): void
    {
        $html = view('errors.500')->render();
        $this->assertStringNotContainsString('data-play', $html);
    }
}
