<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Services\Exchange\DataExchange;
use App\Services\Exchange\ImportOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A540–A542 · Материалы пластика (глянец, металл, мат), сцена карты, единица у цифры. */
class CardMaterialsTest extends TestCase
{
    use RefreshDatabase;

    private Card $card;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        $ex = app(DataExchange::class);
        $ex->import($ex->parse(file_get_contents(base_path('tests/fixtures/cards-demo.json')), 'json'), ImportOptions::fromArray([]));
        $this->card = Card::query()->firstOrFail();
    }

    private function page(): string
    {
        return $this->get(route('cards.show', $this->card))->assertOk()->getContent();
    }

    public function test_dark_face_is_matte_and_light_is_glossy(): void
    {
        $this->card->update(['color' => '#141418', 'material' => null, 'image' => null]);
        $this->assertStringContainsString('is-matte', $this->page());

        $this->card->update(['color' => '#7c3aed']);
        $this->assertStringNotContainsString('is-matte', $this->page());
    }

    public function test_metal_is_not_matte_even_when_dark(): void
    {
        $this->card->update(['color' => '#141418', 'material' => 'metal', 'format' => 'physical', 'image' => null]);
        $html = $this->page();
        $this->assertStringContainsString('is-metal', $html);
        $this->assertStringNotContainsString('is-matte', $html);
    }

    public function test_card_stands_on_stage_and_unit_is_small(): void
    {
        $this->card->update(['monthly_fee' => 5000, 'annual_fee' => null]);
        $html = $this->page();
        $this->assertStringContainsString('card-stage', $html);
        $this->assertStringContainsString('stage-card', $html);
        $this->assertMatchesRegularExpression('~<wbr><small class="fig-unit">/мес</small>~u', $html);
    }

    public function test_package_card_shows_its_cards_on_stage(): void
    {
        $p = \App\Models\ServicePackage::query()->whereHas('cards')->firstOrFail();
        $html = $this->get(route('packages.index'))->assertOk()->getContent();
        $this->assertStringContainsString('class="pkg-stage"', $html); // A544
        $this->assertStringContainsString('в пакете: '.e($p->cards->first()->name), $html);
    }
}
