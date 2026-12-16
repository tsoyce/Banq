<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Group\GroupConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A503 · Общая настройка облака группы: админка и /group/config.json */
class GroupConfigTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    private function payload(array $over = []): array
    {
        $c = GroupConfig::defaults();

        return array_replace(['projects' => $c['projects'], 'author_url' => $c['author_url'], 'id_url' => $c['id_url'], 'texts' => $c['texts']], $over);
    }

    public function test_config_json_is_public_with_cors_and_defaults(): void
    {
        $this->get('/group/config.json')->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonPath('projects.0.id', 'tsoy-in')
            ->assertJsonPath('texts.ru.group', 'Проекты TSOY');
    }

    public function test_admin_saves_order_and_new_project_and_json_follows(): void
    {
        $this->actingAs($this->admin());
        $p = $this->payload();
        $p['projects'] = array_reverse($p['projects']);
        $p['projects'][] = ['id' => 'studio', 'mark' => 'tsoy', 'name' => 'Студия', 'url' => 'https://studio.example', 'ru' => 'Новое', 'en' => 'New'];
        $p['texts']['ru']['group'] = 'Мои проекты';

        $this->get(route('admin.group.index'))->assertOk()->assertSee('Группа TSOY');
        $this->put(route('admin.group.update'), $p)->assertRedirect()->assertSessionHasNoErrors();

        $this->get('/group/config.json')
            ->assertJsonPath('projects.0.id', 'cv')
            ->assertJsonPath('projects.5.name', 'Студия')
            ->assertJsonPath('texts.ru.group', 'Мои проекты')
            ->assertJsonPath('texts.en.group', 'TSOY projects');
    }

    public function test_rejects_non_https_unknown_mark_and_duplicate_ids(): void
    {
        $this->actingAs($this->admin());
        $p = $this->payload();
        $p['projects'][0]['url'] = 'javascript:alert(1)';
        $p['projects'][1]['mark'] = 'evil';
        $p['projects'][2]['id'] = 'tsoy-in';
        $this->put(route('admin.group.update'), $p)
            ->assertSessionHasErrors(['projects.0.url', 'projects.1.mark', 'projects.2.id']);
        $this->get('/group/config.json')->assertJsonPath('projects.0.url', 'https://tsoy.in');
    }

    public function test_only_admin_edits(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'editor']));
        $this->get(route('admin.group.index'))->assertForbidden();
        $this->put(route('admin.group.update'), $this->payload())->assertForbidden();
    }
}
