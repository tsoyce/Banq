<?php

namespace Tests\Feature;

use App\Http\Middleware\GuestPageCache;
use App\Models\NewsSource;
use App\Models\Post;
use App\Models\User;
use App\Services\News\NewsCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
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

    /** A584 · Опрос источника новостей без нового материала страницы не сбрасывает; видимая правка источника — сбрасывает. */
    public function test_service_marks_do_not_drop_cached_pages(): void
    {
        $source = NewsSource::create(['name' => 'Лента', 'url' => 'https://example.com/rss', 'kind' => 'rss', 'is_active' => true]);
        $user = User::factory()->create();
        $this->get('/blog')->assertOk();

        app(NewsCollector::class)->run($source->fresh());
        $this->assertNotNull($source->fresh()->last_fetched_at);
        $user->setRememberToken('abc');
        $user->save();
        $this->assertSame('hit', $this->cacheState($this->get('/blog')));

        $source->fresh()->update(['name' => 'Другая лента']);
        $this->assertSame('miss', $this->cacheState($this->get('/blog')));
        $user->update(['name' => 'Новое имя']);
        $this->assertSame('miss', $this->cacheState($this->get('/blog')));
        $user->delete();
        $this->assertSame('miss', $this->cacheState($this->get('/blog')));
    }

    /** A584 · Страница, собранная до выкладки, ссылается на старый CSS — после смены сборки её не отдаём. */
    public function test_new_build_drops_cached_pages(): void
    {
        $public = sys_get_temp_dir().'/banq-build-'.uniqid();
        File::copyDirectory(public_path('build'), $public.'/build');
        $this->app->usePublicPath($public);
        touch($public.'/build/manifest.json', time() - 500);

        try {
            $this->get('/blog')->assertOk();
            $this->assertSame('hit', $this->cacheState($this->get('/blog')));
            touch($public.'/build/manifest.json', time());
            clearstatcache();
            $this->assertSame('miss', $this->cacheState($this->get('/blog')));
        } finally {
            File::deleteDirectory($public);
        }
    }

    /** A598 · Собранное посреди выкладки не остаётся в кеше: release.json пишется последним. */
    public function test_finished_deploy_drops_cached_pages(): void
    {
        $file = storage_path('app/release.json');
        $old = is_file($file) ? [file_get_contents($file), filemtime($file)] : null;
        try {
            file_put_contents($file, '{"sha":"a"}');
            touch($file, time() - 500);
            clearstatcache();
            $this->get('/')->assertOk();
            $this->assertStringContainsString('hit', (string) $this->get('/')->headers->get('Server-Timing'));
            touch($file, time());
            clearstatcache();
            $this->assertStringNotContainsString('hit', (string) $this->get('/')->headers->get('Server-Timing'));
        } finally {
            $old ? file_put_contents($file, $old[0]) && touch($file, $old[1]) : @unlink($file);
        }
    }

    /** A584 · Сброс перезаписывает файл страницы, а не заводит новый; просроченное удаляет banq:cache-prune. */
    public function test_file_cache_does_not_grow_and_expired_files_are_pruned(): void
    {
        $dir = sys_get_temp_dir().'/banq-cache-'.uniqid();
        config(['cache.stores.file.path' => $dir, 'cache.default' => 'file']);
        Cache::forgetDriver('file');
        $pages = fn () => count(array_filter(File::allFiles($dir), fn ($f) => str_contains($f->getContents(), 'stamp')));

        try {
            foreach (range(1, 3) as $i) {
                GuestPageCache::bump();
                $this->assertSame('miss', $this->cacheState($this->get('/blog')));
            }
            $this->assertSame(1, $pages());

            Cache::forever('banq.test.forever', 1);
            Cache::put('banq.test.live', 1, 3600);
            File::put($dir.'/.gitignore', '1000000000');
            $this->travel(10)->minutes();
            $this->artisan('banq:cache-prune')->assertSuccessful();
            $this->assertSame(0, $pages());
            $this->assertSame([1, 1], [Cache::get('banq.test.forever'), Cache::get('banq.test.live')]);
            $this->assertFileExists($dir.'/.gitignore');
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
