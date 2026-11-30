<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Widget;
use App\Widgets\WidgetRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A260–A262 · Айдентика: градиент знака TA, плитки T·S·O·Y в подвале, «От автора» на главной. */
class IdentityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    public function test_author_widget_shows_founder_posts_without_news(): void
    {
        $founder = $this->admin();
        Post::create(['title' => 'Моё мнение о кэшбэке', 'slug' => 'opinion', 'status' => 'published', 'published_at' => now()->subHour(), 'kind' => 'article', 'author_id' => $founder->id]);
        Post::create(['title' => 'Короткая новость рынка', 'slug' => 'news-1', 'status' => 'published', 'published_at' => now()->subMinutes(5), 'kind' => 'news', 'author_id' => $founder->id]);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('class="card author-w', $html);
        $this->assertMatchesRegularExpression('~author-w-posts.*Моё мнение о кэшбэке~s', $html);
        $this->assertDoesNotMatchRegularExpression('~author-w-posts(?:(?!</ol>).)*Короткая новость~s', $html);
        $this->assertStringContainsString($founder->name, $html);
    }

    public function test_author_widget_hidden_without_posts_and_footer_has_tiles(): void
    {
        $this->admin();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('class="card author-w', $html);
        $this->assertStringContainsString('class="footer-tiles"', $html);
        $this->assertSame(4, substr_count($html, 'style="--i:'));
    }

    public function test_migration_puts_author_after_hero_in_customised_zone(): void
    {
        Widget::query()->where('area', 'home_top')->delete();
        Widget::create(['area' => 'home_top', 'type' => 'hero', 'sort' => 0, 'settings' => []]);
        Widget::create(['area' => 'home_top', 'type' => 'pulse', 'sort' => 1, 'settings' => []]);

        $m = require database_path('migrations/2026_11_30_026000_add_author_widget.php');
        $m->up();
        $m->up(); // второй раз — без дубля

        $this->assertSame(['hero', 'author', 'pulse'], Widget::query()->where('area', 'home_top')->orderBy('sort')->pluck('type')->all());
        $this->assertSame('author', app(WidgetRegistry::class)->defaults('home_top')[1][0]);
    }
}
