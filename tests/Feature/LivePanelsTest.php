<?php

namespace Tests\Feature;

use App\Services\Import\DepositImporter;
use Database\Seeders\BankSeeder;
use Database\Seeders\PaymentSystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A530–A533 · Живые панели главной: баннер рейтингов с лидером и топом, плитки продуктов со своими картинками. */
class LivePanelsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    public function test_empty_site_keeps_plain_tiles(): void
    {
        $this->homeWidgets(['ratings', []], ['products', []]);
        $this->get('/')->assertOk()
            ->assertSee('ratingBanner(', false)
            ->assertDontSee('class="prod-bars"', false)
            ->assertDontSee('class="prod-stack"', false)
            ->assertDontSee('rb-leader', false);
    }

    public function test_home_panels_show_leader_top_and_rates(): void
    {
        (new BankSeeder)->run();
        (new PaymentSystemSeeder)->run();
        app(DepositImporter::class)->import(base_path('tests/fixtures/deposits-matrix.xlsx'), 'deposits.xlsx', sheets: ['Лист2']);

        $this->homeWidgets(['ratings', []], ['products', []]);
        $res = $this->get('/')->assertOk();
        $html = $res->getContent();

        // A530 · лидер и пять строк топа, первая выделена
        $this->assertSame(5, substr_count($html, 'class="rb-row"'));
        $this->assertSame(5, substr_count($html, 'class="rb-leader"'));
        $this->assertStringContainsString(':class="i === 0 && \'is-on\'"', $html);
        $this->assertStringContainsString('class="rb-meter"', $html);

        // A532 · столбики ставок и лучшая ставка числом; A533 · знаки систем
        $this->assertStringContainsString('class="prod-bars"', $html);
        $this->assertMatchesRegularExpression('/class="prod-num">\d+,\d{2}%/u', $html);
        $this->assertStringContainsString('class="prod-marks"', $html);
    }

    public function test_banner_script_pauses_and_respects_reduced_motion(): void
    {
        $js = file_get_contents(resource_path('js/app.js'));
        $this->assertMatchesRegularExpression("/Alpine\\.data\\('ratingBanner'[\\s\\S]{0,400}if \\(reduced \\|\\| !interval\\) return;[\\s\\S]{0,200}!this\\.paused/", $js);
    }
}
