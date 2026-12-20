<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A563 · Кеш готовых страниц для гостей: что кешируется, что нет, токен формы, просмотры, сброс при правке. */
class GuestPageCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        config(['banq.page_cache.ttl' => 120, 'cache.default' => 'array']);
        // сборщики курсов, ставки и новостей после ответа сохраняют свежие данные — и законно сбрасывают кеш;
        // здесь меряем сам кеш, поэтому внешние источники молчат (в CI сеть есть, локально — нет)
        Http::fake(fn () => Http::response('', 503));
        Cache::flush();
    }

    private function cacheState(\Illuminate\Testing\TestResponse $r): ?string
    {
        preg_match('/cache;desc=(\w+)/', (string) $r->headers->get('Server-Timing'), $m);

        return $m[1] ?? null;
    }

    private function makePost(): Post
    {
        return Post::create(['title' => 'Кешируемый материал', 'slug' => 'cached-post', 'status' => 'published', 'published_at' => now()->subHour(),
            'kind' => 'article', 'type' => 'post', 'body' => '<p>Текст.</p>']);
    }

    public function test_second_guest_view_comes_from_cache_with_own_csrf_token(): void
    {
        $this->assertSame('miss', $this->cacheState($this->get('/')->assertOk()));

        $this->flushSession();
        $r = $this->get('/')->assertOk();
        $this->assertSame('hit', $this->cacheState($r));
        $this->assertStringContainsString('content="'.session()->token().'"', $r->getContent());
        $this->assertStringNotContainsString('@@banq-csrf@@', $r->getContent());
    }

    public function test_not_cached_for_users_query_strings_and_flash(): void
    {
        $this->get('/blog')->assertOk();
        $this->assertSame('hit', $this->cacheState($this->get('/blog')));

        $this->assertNull($this->cacheState($this->get('/blog?page=1')));
        $this->assertNull($this->cacheState($this->withSession(['status' => 'Сохранено'])->get('/blog')), 'сообщение в сессии — свежая страница');
        $this->flushSession();
        $this->assertNull($this->cacheState($this->withSession(['x' => 1, '_flash' => ['old' => ['x'], 'new' => []]])->get('/blog')), 'флеш после формы');

        $this->actingAs(User::factory()->create());
        $this->assertNull($this->cacheState($this->get('/blog')));
    }

    public function test_saving_a_model_drops_cached_pages(): void
    {
        $this->get('/blog')->assertOk();
        $this->assertSame('hit', $this->cacheState($this->get('/blog')));

        $this->makePost();
        $r = $this->get('/blog');
        $this->assertSame('miss', $this->cacheState($r));
        $r->assertSee('Кешируемый материал');
    }

    public function test_post_views_are_counted_on_cache_hits(): void
    {
        $post = $this->makePost();
        $this->get('/blog/cached-post')->assertOk();
        $this->assertSame(1, $post->fresh()->views);

        $this->assertSame('hit', $this->cacheState($this->get('/blog/cached-post')));
        $this->assertSame(1, $post->fresh()->views, 'та же сессия — второй раз не считается');

        $this->flushSession();
        $this->assertSame('hit', $this->cacheState($this->get('/blog/cached-post')));
        $this->assertSame(2, $post->fresh()->views);
    }
}
