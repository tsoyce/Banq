<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A564 · /brand: обложки и логотипы рисуются в браузере, страница в макете сайта и не индексируется. */
class BrandPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    public function test_brand_page_renders_covers_and_logos(): void
    {
        $this->get('/brand')->assertOk()
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertSee('id="list"', false)
            ->assertSee("id:'youtube'", false)
            ->assertSee("logo:'avatar'", false)
            ->assertSee('.cov .item{', false)
            ->assertDontSee(':root{', false);
    }

    public function test_author_page_links_to_brand(): void
    {
        User::factory()->create(['role' => 'admin']);
        $this->get('/author')->assertOk()->assertSee(route('brand'), false);
    }
}
