<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Support\Blog\YoutubeThumbs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A285 · Превью YouTube скачивает сервер, посетитель получает картинку с нашего домена. */
class YoutubeThumbsTest extends TestCase
{
    use RefreshDatabase;

    private string $id = 'TestVid_123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        @unlink(YoutubeThumbs::path($this->id));
    }

    protected function tearDown(): void
    {
        @unlink(YoutubeThumbs::path($this->id));
        parent::tearDown();
    }

    private function makePost(): Post
    {
        return Post::create(['title' => 'С видео', 'slug' => 'with-video', 'status' => 'published', 'published_at' => now()->subHour(),
            'body' => '<p>Текст</p><div data-embed="youtube" data-slug="'.$this->id.'"></div>']);
    }

    public function test_thumbnail_is_fetched_on_save_and_served_from_own_domain(): void
    {
        $jpeg = "\xFF\xD8\xFF\xE0".str_repeat('x', 5000);
        Http::fake([
            'i.ytimg.com/vi/'.$this->id.'/maxresdefault.jpg' => Http::response('', 404),
            'i.ytimg.com/vi/'.$this->id.'/sddefault.jpg' => Http::response($jpeg),
        ]);

        $html = $this->get('/blog/'.$this->makePost()->slug)->assertOk()->getContent();

        $this->assertFileExists(YoutubeThumbs::path($this->id));
        $this->assertStringContainsString('class="yt-facade has-thumb"', $html);
        $this->assertStringContainsString('<img class="yt-thumb" src="/uploads/yt/'.$this->id.'.jpg"', $html);
        $this->assertStringNotContainsString('ytimg.com', $html, 'посетитель не ходит на YouTube до нажатия');
    }

    public function test_no_network_keeps_gradient_and_saves_post(): void
    {
        Http::fake(['*' => Http::response('<html>blocked</html>', 200)]);

        $html = $this->get('/blog/'.$this->makePost()->slug)->assertOk()->getContent();

        $this->assertFileDoesNotExist(YoutubeThumbs::path($this->id));
        $this->assertStringContainsString('class="yt-facade" data-yt="'.$this->id.'"', $html);
        $this->assertStringNotContainsString('yt-thumb', $html);
    }

    public function test_command_fills_missing_thumbnails(): void
    {
        Post::withoutEvents(fn () => $this->makePost()); // как перенесённая статья: превью ещё нет
        Http::fake(['i.ytimg.com/*' => Http::response("\xFF\xD8\xFF".str_repeat('y', 4000))]);

        $this->artisan('banq:youtube-thumbs')->expectsOutputToContain('Скачано превью: 1')->assertSuccessful();
        $this->assertFileExists(YoutubeThumbs::path($this->id));
    }
}
