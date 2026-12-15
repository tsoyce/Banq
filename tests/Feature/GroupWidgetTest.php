<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A480 · Виджет группы TSOY: файл на месте, кнопка в шапке, плашка в подвале, имя в приветствии. */
class GroupWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    public function test_widget_file_is_served_and_lists_the_group(): void
    {
        $js = file_get_contents(public_path('group/tsoy-group.js'));
        $this->assertStringContainsString("customElements.define('tsoy-group'", $js);
        foreach (['tsoy-in', 'tsoy-id', 'tsoy-cloud', 'xsatsu', 'cv'] as $id) {
            $this->assertStringContainsString("id: '{$id}'", $js);
        }
    }

    public function test_pages_load_widget_and_show_button_and_footer_plaque(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('group/tsoy-group.js', false)
            ->assertSee('<tsoy-group look="logo" here="tsoy-in"', false) // A502: облако у логотипа
            ->assertDontSee('<tsoy-group look="icon"', false)
            ->assertSee('<tsoy-group look="created" lang="en" here="tsoy-in">', false);
    }

    public function test_greeting_gets_first_name_of_signed_in_user(): void
    {
        $u = User::factory()->create(['name' => 'Артём Цой']);
        $this->actingAs($u)->get('/')->assertOk()->assertSee('name="Артём"', false);
    }
}
