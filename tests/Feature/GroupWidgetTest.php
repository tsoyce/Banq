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

    /** A546: у каждого знака есть облик кнопки, а страница грузит ту версию виджета, что в файле (иначе кэш отдаст старую). */
    public function test_each_service_dresses_the_button_and_head_loads_current_version(): void
    {
        $js = file_get_contents(public_path('group/tsoy-group.js'));
        foreach (['tsoy', 'tsoy-in', 'tsoy-id', 'tsoy-cloud', 'cv', 'xsatsu'] as $svc) {
            $this->assertMatchesRegularExpression("/'{$svc}':\s*\{[^\n]*\n?[^\n]*ui: \{ acc: \['#[0-9a-f]{6}', '#[0-9a-f]{6}'\]/", $js, $svc);
        }
        $this->assertStringContainsString("sk.css", $js);
        $this->assertStringContainsString("var(--tsoy-group-radius", $js);
        $this->assertSame(1, preg_match("/var VERSION = '([\d.]+)'/", $js, $m));
        $head = file_get_contents(resource_path('views/partials/head.blade.php'));
        $this->assertStringContainsString("group/tsoy-group.js') }}?v={$m[1]}", $head);
        // 1.5.1: копии на сайтах зовут свежий файл отсюда; сам источник грузит себя (data-local), а не прод tsoy.in
        $this->assertStringContainsString("'https://tsoy.in/group/tsoy-group.js'", $js);
        $this->assertStringContainsString("s.setAttribute('data-remote', '')", $js);
        $this->assertMatchesRegularExpression('/tsoy-group\.js[^>]*data-local/', $head);
    }

    /** A599: проект на tajelo.ru — TAJELO, и в виджете, и в сохранённой настройке (своё имя владельца не трогаем). */
    public function test_tajelo_is_named_tajelo_everywhere(): void
    {
        $this->assertStringContainsString("'tsoy-cloud': { name: 'TAJELO'", file_get_contents(public_path('group/tsoy-group.js')));
        // A600: в облаке у TAJELO свой логотип картинкой внутри файла (data: проходит CSP входа TSOY ID)
        $js = file_get_contents(public_path('group/tsoy-group.js'));
        $this->assertMatchesRegularExpression("/var TAJELO_LOGO = 'data:image\\/webp;base64,[A-Za-z0-9+\\/=]{500,}'/", $js);
        $this->assertStringContainsString("tex: 'dots', img: TAJELO_LOGO,", $js);
        $this->assertStringContainsString('<span class="tile pic"><img src="', $js);
        $this->assertSame('TAJELO', \App\Support\Group\GroupConfig::defaults()['projects'][2]['name']);

        $cfg = \App\Support\Group\GroupConfig::defaults();
        $cfg['projects'][2]['name'] = 'TSOY.CLOUD';
        $cfg['projects'][3]['name'] = 'Своё имя';
        app(\App\Support\Settings::class)->set(['group.config' => $cfg], 'group');
        $migration = require database_path('migrations/2026_12_23_010000_rename_tsoy_cloud_to_tajelo_in_group.php');
        $migration->up();
        $names = array_column(\App\Support\Group\GroupConfig::get()['projects'], 'name');
        $this->assertSame('TAJELO', $names[2]);
        $this->assertSame('Своё имя', $names[3]);
        $this->getJson('/group/config.json')->assertOk()->assertJsonPath('projects.2.name', 'TAJELO');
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
