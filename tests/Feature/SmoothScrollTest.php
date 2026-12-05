<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A280–A284 · Статья на телефоне: ничего не перерисовывается каждый кадр, фото раскодируются фоном, разметка страницы чистая. */
class SmoothScrollTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Http::fake(['*' => Http::response('', 404)]); // превью YouTube (A285) — без сети
    }

    private function makePost(): Post
    {
        return Post::create([
            'title' => 'Обзор с видео', 'slug' => 'video-review', 'status' => 'published', 'published_at' => now()->subHour(),
            'body' => '<p>Текст</p><figure data-gallery="grid"><figure><img src="/uploads/a.jpg" alt="" loading="lazy"></figure></figure><div data-embed="youtube" data-slug="0D2nFzErFb8"></div>',
        ]);
    }

    public function test_article_images_decode_async_and_markup_is_clean(): void
    {
        $html = $this->get('/blog/'.$this->makePost()->slug)->assertOk()->getContent();

        $this->assertStringContainsString('<img decoding="async" src="/uploads/a.jpg"', $html);
        // A284: «@context» в Blade считался директивой — в JSON-LD попадал PHP-код
        $this->assertStringContainsString('"@context":"https://schema.org"', $html);
        $this->assertStringNotContainsString('<?php', $html);
        // флаг не берёт заголовок страницы в title
        $this->assertStringNotContainsString('title="Обзор с видео"', $html);
    }

    public function test_no_per_frame_repaint_in_styles(): void
    {
        $app = file_get_contents(resource_path('css/app.css'));
        preg_match('/\.topline::after \{[^}]*\}/s', $app, $m);
        $this->assertStringContainsString('animation: flow-x', $m[0], 'лента анимируется transform-ом');
        $this->assertStringNotContainsString('background-size', $m[0]);

        preg_match('/\.yt-play \{[^}]*\}/s', file_get_contents(resource_path('css/blog.css')), $m);
        $this->assertStringNotContainsString('backdrop-filter', $m[0]);
    }

    public function test_long_article_reveals_on_enter_not_on_area_share(): void
    {
        // A286: лист статьи выше 8 экранов не набирал 12% площади в окне телефона и оставался прозрачным
        preg_match('/Появление блоков\s*\n(?:\/\/[^\n]*\n)*const io = new IntersectionObserver\(.*?\}\), (\{[^}]*\})\);/s', file_get_contents(resource_path('js/app.js')), $m);
        $this->assertNotEmpty($m, 'наблюдатель появления блоков найден');
        $this->assertStringContainsString('threshold: 0,', $m[1]);
    }
}
