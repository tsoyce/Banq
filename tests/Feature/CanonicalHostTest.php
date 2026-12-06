<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A317 · переезд домена: старый хост → один 301 на APP_URL с тем же путём и запросом. */
class CanonicalHostTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        config(['app.url' => 'https://new.example', 'banq.host_aliases' => ['old.example', 'www.new.example']]);
    }

    public function test_alias_host_redirects_with_path_and_query(): void
    {
        $this->get('https://old.example/blog/some-post?utm=1')
            ->assertStatus(301)->assertRedirect('https://new.example/blog/some-post?utm=1');
        $this->get('https://www.new.example/')->assertStatus(301)->assertRedirect('https://new.example/');
    }

    public function test_main_host_and_unknown_hosts_pass(): void
    {
        $this->get('https://new.example/robots.txt')->assertOk();
        $this->get('https://other.example/robots.txt')->assertOk();
    }

    public function test_post_is_not_redirected(): void
    {
        $this->post('https://old.example/sso/backchannel')->assertDontSee('new.example');
        $this->assertNotSame(301, $this->post('https://old.example/sso/backchannel')->getStatusCode());
    }

    public function test_off_without_aliases_or_when_app_url_is_the_alias(): void
    {
        config(['banq.host_aliases' => []]);
        $this->get('https://old.example/robots.txt')->assertOk();

        config(['banq.host_aliases' => ['old.example'], 'app.url' => 'https://old.example']);
        $this->get('https://old.example/robots.txt')->assertOk();
    }
}
