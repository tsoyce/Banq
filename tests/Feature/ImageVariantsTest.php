<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Support\Blog\PostRenderer;
use App\Support\Media\ImageVariants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** A566–A568 · WebP-копии картинок: что делается, что пропускается, как убирается; раздел «Сайт → Картинки»; srcset на страницах. */
class ImageVariantsTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        $this->root = sys_get_temp_dir().'/banq-img-'.uniqid();
        File::ensureDirectoryExists($this->root.'/uploads/blog');
        File::ensureDirectoryExists($this->root.'/images');
        $this->bindImages();
    }

    /** scoped, как в AppServiceProvider: TestCase::call сбрасывает scoped перед каждым запросом — instance() бы потерялся. */
    private function bindImages(): void
    {
        $this->app->scoped(ImageVariants::class, fn () => new ImageVariants($this->root, $this->root.'/images.json'));
        $this->app->forgetScopedInstances();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function images(): ImageVariants
    {
        return app(ImageVariants::class);
    }

    /** Похожая на фото картинка: плавные переходы и пятна, сохранена в jpg высокого качества (как с камеры). */
    private function photo(string $rel, int $w = 1800, int $h = 1000): string
    {
        $img = imagecreatetruecolor($w, $h);
        for ($x = 0; $x < $w; $x += 2) {
            imagefilledrectangle($img, $x, 0, $x + 1, $h, imagecolorallocate($img, (int) (255 * $x / $w), 120, (int) (255 - 255 * $x / $w)));
        }
        for ($i = 0; $i < 60; $i++) {
            imagefilledellipse($img, ($i * 97) % $w, ($i * 61) % $h, 30 + $i * 3, 20 + $i * 2, imagecolorallocate($img, ($i * 40) % 256, ($i * 70) % 256, ($i * 15) % 256));
        }
        imagejpeg($img, $this->root.'/'.$rel, 95);

        return $rel;
    }

    public function test_photo_gets_webp_of_every_width_and_full(): void
    {
        $rel = $this->photo('uploads/blog/a-ab12cd.jpg');

        $r = $this->images()->run();

        $this->assertSame(1, $r['done']);
        $entry = $this->images()->manifest()[$rel];
        $this->assertSame([1800, 1000], [$entry['w'], $entry['h']]);
        $this->assertSame(['320', '640', '960', '1440', 'full'], array_map('strval', array_keys($entry['v'])));
        foreach ([320, 640, 960, 1440] as $width) {
            $file = $this->images()->variantFile($rel, $width);
            $this->assertFileExists($file);
            $this->assertSame($width, getimagesize($file)[0]);
            $this->assertSame('image/webp', getimagesize($file)['mime']);
        }
        $this->assertSame(1800, getimagesize($this->images()->variantFile($rel, 'full'))[0], 'полная ширина не шире оригинала');
        $this->assertFileExists($this->root.'/'.$rel, 'оригинал на месте');
    }

    public function test_nothing_is_redone_until_original_or_quality_changes(): void
    {
        $rel = $this->photo('uploads/blog/a-ab12cd.jpg', 700, 400);
        $this->images()->run();

        $this->assertSame(0, $this->images()->run()['done']);

        $this->photo($rel, 900, 500);
        touch($this->root.'/'.$rel, time() + 5);
        $this->assertSame(1, $this->images()->run()['done']);
        $this->assertSame(900, $this->images()->manifest()[$rel]['w']);

        $this->assertSame(1, $this->images()->run(70)['done'], 'новое качество — пересобрать');
    }

    public function test_transparent_png_keeps_alpha_and_too_heavy_copy_is_not_kept(): void
    {
        $png = imagecreatetruecolor(1200, 600);
        imagealphablending($png, false);
        imagesavealpha($png, true);
        imagefill($png, 0, 0, imagecolorallocatealpha($png, 0, 0, 0, 127));
        for ($i = 0; $i < 400; $i++) {
            imagefilledellipse($png, 100 + ($i * 37) % 1000, 100 + ($i * 53) % 400, 40, 40, imagecolorallocatealpha($png, ($i * 5) % 256, ($i * 11) % 256, 90, 0));
        }
        imagepng($png, $this->root.'/images/big.png');
        $tiny = imagecreatetruecolor(400, 200); // простой значок: PNG сжимает его лучше WebP
        imagealphablending($tiny, false);
        imagesavealpha($tiny, true);
        imagefill($tiny, 0, 0, imagecolorallocatealpha($tiny, 0, 0, 0, 127));
        imagefilledellipse($tiny, 200, 100, 300, 150, imagecolorallocate($tiny, 200, 30, 30));
        imagepng($tiny, $this->root.'/images/tiny.png');

        $this->images()->run();
        $map = $this->images()->manifest();

        $copy = imagecreatefromwebp($this->images()->variantFile('images/big.png', 640));
        $this->assertSame(127, (imagecolorat($copy, 1, 1) >> 24) & 0x7F, 'прозрачный угол остался прозрачным');
        $this->assertSame([], $map['images/tiny.png']['v'], 'WebP не легче крошечного PNG — по адресу копии отдаётся оригинал');
        $this->assertFileDoesNotExist($this->images()->variantFile('images/tiny.png', 'full'));
    }

    public function test_broken_file_is_skipped_with_reason_and_others_go_on(): void
    {
        file_put_contents($this->root.'/uploads/blog/broken.jpg', 'не картинка');
        file_put_contents($this->root.'/uploads/blog/anim.gif', 'GIF89a');
        $this->photo('uploads/blog/ok.jpg', 500, 300);

        $r = $this->images()->run();

        $this->assertSame(2, $r['total'], 'GIF и SVG не берутся');
        $this->assertArrayHasKey('uploads/blog/broken.jpg', $r['failed']);
        $this->assertNotEmpty($this->images()->manifest()['uploads/blog/ok.jpg']['v']);
        $this->assertSame(1, $this->images()->stats()['skipped']);
    }

    public function test_removed_original_takes_its_copies_away(): void
    {
        $rel = $this->photo('uploads/blog/gone.jpg', 700, 400);
        $this->images()->run();
        $this->assertFileExists($this->images()->variantFile($rel, 640));

        unlink($this->root.'/'.$rel);
        $r = $this->images()->run();

        $this->assertSame(1, $r['removed']);
        $this->assertFileDoesNotExist($this->images()->variantFile($rel, 640));
        $this->assertArrayNotHasKey($rel, $this->images()->manifest());
    }

    public function test_time_budget_leaves_the_rest_for_next_run(): void
    {
        $this->photo('uploads/blog/a.jpg', 500, 300);
        $this->photo('uploads/blog/b.jpg', 500, 300);

        $r = $this->images()->run(80, 0.0);

        $this->assertSame(1, $r['done'], 'хотя бы один за проход');
        $this->assertSame(1, $r['pending']);
        $this->assertSame(1, $this->images()->run()['done']);
    }

    public function test_command_and_admin_page(): void
    {
        $rel = $this->photo('uploads/blog/a.jpg', 700, 400);
        $this->artisan('banq:images')->assertSuccessful();
        $this->assertFileExists($this->images()->variantFile($rel, 640));

        $this->actingAs(User::factory()->create(['role' => 'editor']))->get('/admin/images')->assertForbidden();
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/images')->assertOk()->assertSee('Картинки')->assertSee('1 <span class="text-base muted">из 1</span>', false);

        $this->actingAs($admin)->put('/admin/images', ['webp' => '0', 'quality' => 70])->assertRedirect();
        $this->assertFalse((bool) settings('images.webp'));
        $this->assertSame(70, (int) settings('images.quality'));
        $this->actingAs($admin)->post('/admin/images/run')->assertSessionHasErrors('run');

        $this->actingAs($admin)->put('/admin/images', ['webp' => '1', 'quality' => 70]);
        $this->actingAs($admin)->post('/admin/images/run')->assertSessionHas('status');
        $this->assertSame(70, $this->images()->manifest()[$rel]['q']);

        $this->actingAs($admin)->delete('/admin/images')->assertRedirect();
        $this->assertFileDoesNotExist($this->images()->variantFile($rel, 640));
        $this->assertSame([], $this->images()->manifest());
    }

    /** A568 · srcset: копии нужной ширины + оригинал по прежнему адресу; чужое, SVG и без копий — пусто. */
    public function test_srcset_lists_existing_copies_and_original(): void
    {
        $rel = $this->photo('uploads/blog/a b.jpg', 1000, 600);
        $this->images()->run();

        $a = $this->images()->attributes('/uploads/blog/a b.jpg', '100vw');
        $this->assertSame('/img/320/uploads/blog/a%20b.jpg 320w, /img/640/uploads/blog/a%20b.jpg 640w, /img/960/uploads/blog/a%20b.jpg 960w, /uploads/blog/a%20b.jpg 1000w', $a['srcset']);
        $this->assertSame([1000, 600, '100vw'], [$a['width'], $a['height'], $a['sizes']]);
        $this->assertSame($a, $this->images()->attributes(asset('uploads/blog/a%20b.jpg'), '100vw'), 'адрес от asset() — тоже свой');

        foreach (['https://example.com/uploads/blog/a b.jpg', '/uploads/blog/x.svg', '/uploads/blog/none.jpg', null, '/uploads/../.env'] as $src) {
            $this->assertSame([], $this->images()->attributes($src, '100vw'), (string) $src);
        }
        $this->assertStringNotContainsString('width=', (string) img_attrs('/'.$rel, '64px'), 'в сетках размер из атрибута раздувает ячейку');
        $this->assertStringContainsString('width="1000"', (string) img_attrs('/'.$rel, '64px', true));

        app(\App\Support\Settings::class)->set(['images.webp' => false], 'images');
        $this->bindImages();
        $this->assertSame([], $this->images()->attributes('/'.$rel, '100vw'), 'выключено — srcset пропадает со страниц');
    }

    public function test_post_body_and_cover_get_srcset(): void
    {
        $this->photo('uploads/blog/body.jpg', 1000, 600);
        $this->photo('uploads/blog/cover.jpg', 1000, 600);
        $this->images()->run();
        $post = Post::create(['title' => 'С фото', 'slug' => 'with-photo', 'status' => 'published', 'published_at' => now()->subHour(),
            'cover' => '/uploads/blog/cover.jpg',
            'body' => '<p>Текст</p><p><img src="/uploads/blog/body.jpg" alt="Фото"></p><p><img src="/uploads/blog/body.jpg" width="500" alt=""></p><p><img src="https://example.com/x.jpg" alt=""></p>']);

        $html = app(PostRenderer::class)->render($post)['html'];
        $this->assertStringContainsString('<img srcset="/img/320/uploads/blog/body.jpg 320w', $html);
        $this->assertStringContainsString('sizes="'.PostRenderer::BODY_SIZES.'" width="1000" height="600"', $html, 'в тексте — с размерами, чтобы не прыгал');
        $this->assertStringContainsString('width="500"', $html, 'свой размер автора не трогаем');
        $this->assertSame(1, substr_count($html, 'width="1000"'));
        $this->assertMatchesRegularExpression('#<img decoding="async" src="https://example.com/x.jpg"#', $html, 'чужая картинка как была');

        $page = $this->get($post->url())->assertOk()->getContent();
        $this->assertStringContainsString('srcset="/img/320/uploads/blog/cover.jpg 320w', $page, 'обложка');
    }

    public function test_purge_removes_index_for_pages(): void
    {
        $rel = $this->photo('uploads/blog/a.jpg', 700, 400);
        $this->images()->run();
        $this->assertFileExists($this->root.'/images.php');

        $this->images()->purge();
        $this->assertFileDoesNotExist($this->root.'/images.php');
        $this->assertSame([], $this->images()->attributes('/'.$rel, '100vw'));
    }

    public function test_index_appears_for_copies_made_before_it(): void
    {
        // A569 · копии сделаны до A568: манифест есть, индекса нет — следующий проход его пишет
        $rel = $this->photo('uploads/blog/a.jpg', 700, 400);
        $this->images()->run();
        unlink($this->root.'/images.php');

        $this->assertSame(0, $this->images()->run()['done']);
        $this->assertFileExists($this->root.'/images.php');
        $this->assertStringContainsString('/img/640/', $this->images()->attributes('/'.$rel, '100vw')['srcset'] ?? '');
    }
}
