<?php

namespace Tests\Feature;

use App\Support\Blog\PostRenderer;
use Tests\TestCase;

/** A216–A217 · страницы не тянут чужие серверы до действия посетителя (без VPN в РФ/КЗ они висли). */
class ExternalResourcesTest extends TestCase
{
    public function test_youtube_embed_is_a_facade_without_iframe(): void
    {
        $html = app(PostRenderer::class)->embed('youtube', '0D2nFzErFb8');

        $this->assertStringContainsString('class="yt-facade" data-yt="0D2nFzErFb8"', $html);
        $this->assertStringContainsString('https://www.youtube.com/watch?v=0D2nFzErFb8', $html);
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertSame('', app(PostRenderer::class)->embed('youtube', 'bad"id'));
    }

    public function test_layouts_do_not_load_google_fonts(): void
    {
        foreach (['partials/head.blade.php', 'errors/layout.blade.php'] as $view) {
            $this->assertStringNotContainsString('fonts.googleapis.com', file_get_contents(resource_path('views/'.$view)), $view);
        }
    }
}
