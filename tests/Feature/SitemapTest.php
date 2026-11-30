<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A251 · карта сайта и robots.txt — адреса от APP_URL. */
class SitemapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    public function test_sitemap_lists_published_posts_and_sections(): void
    {
        $author = User::factory()->create(['role' => 'admin']);
        Post::query()->create(['type' => 'post', 'title' => 'Опубликовано', 'slug' => 'live', 'body' => '<p>x</p>', 'status' => 'published', 'published_at' => now()->subDay(), 'author_id' => $author->id]);
        Post::query()->create(['type' => 'post', 'title' => 'Черновик', 'slug' => 'draft-one', 'body' => '<p>x</p>', 'status' => 'draft', 'author_id' => $author->id]);

        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertStringStartsWith('<?xml', ltrim($xml));
        $this->assertStringContainsString('<loc>'.url('/blog/live').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('banks.index').'</loc>', $xml);
        $this->assertStringNotContainsString('draft-one', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function test_robots_points_to_sitemap(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.route('sitemap'), false)->assertSee('Disallow: /admin', false);
    }
}
