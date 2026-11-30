<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Services\WordPress\WpMedia;
use App\Support\Blog\BrokenImages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A253 · недостающие картинки: чужие картинки в текстах → свой файл, остальной текст не меняется. */
class BrokenImagesTest extends TestCase
{
    use RefreshDatabase;

    private const ONEDRIVE = 'https://api.onedrive.com/v1.0/shares/s!AsokJ7mVPWIokxLcu_febTku2gNx/root/content';

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path(WpMedia::DIR));
        parent::tearDown();
    }

    private function jpeg(): string
    {
        $im = imagecreatetruecolor(30, 20);
        ob_start();
        imagejpeg($im);

        return ob_get_clean();
    }

    private function makePost(User $author): Post
    {
        return Post::query()->create(['type' => 'post', 'title' => 'АТФ', 'slug' => 'atf', 'status' => 'published', 'published_at' => now(), 'author_id' => $author->id,
            'body' => '<p>Текст до.</p><figure><img src="'.self::ONEDRIVE.'" alt="Карта"></figure><p><img src="/uploads/own.jpg"></p>'
                .'<p><img src="https://sun9.userapi.com/a.jpg?size=1&amp;type=album"></p><p>Текст после.</p>']);
    }

    public function test_lists_external_images_and_replaces_with_upload(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $post = $this->makePost($admin);

        $rows = app(BrokenImages::class)->list();
        $this->assertCount(1, $rows);
        $srcs = collect($rows[0]['images'])->pluck('src')->all();
        $this->assertEqualsCanonicalizing([self::ONEDRIVE, 'https://sun9.userapi.com/a.jpg?size=1&type=album'], $srcs);
        $this->assertSame('https://1drv.ms/i/s!AsokJ7mVPWIokxLcu_febTku2gNx', BrokenImages::openUrl(self::ONEDRIVE));

        $this->actingAs($admin)->get(route('admin.broken-images.index'))->assertOk()->assertSee('АТФ')->assertSee('1drv.ms/i/', false);

        $file = UploadedFile::fake()->createWithContent('atf2.jpg', $this->jpeg());
        $this->actingAs($admin)->from(route('admin.broken-images.index'))
            ->post(route('admin.broken-images.upload', $post->id), ['src' => self::ONEDRIVE, 'file' => $file])
            ->assertRedirect(route('admin.broken-images.index'))->assertSessionHas('status');

        $body = $post->refresh()->body;
        $this->assertStringNotContainsString('onedrive', $body);
        $this->assertMatchesRegularExpression('#<img src="/uploads/blog/wp/\d{4}/\d{2}/atf2-[0-9a-f]+-[0-9a-f]{6}\.jpg" alt="Карта">#', $body);
        $this->assertStringContainsString('<p>Текст до.</p>', $body);
        $this->assertStringContainsString('<img src="/uploads/own.jpg">', $body);
        preg_match('#src="(/uploads/blog/wp/[^"]+)"#', $body, $m);
        $this->assertFileExists(public_path(ltrim($m[1], '/')));
    }

    public function test_server_fetch_handles_escaped_src_and_rejects_non_images(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $post = $this->makePost($admin);
        Http::fake(['sun9.userapi.com/*' => Http::response($this->jpeg()), '*' => Http::response('', 404)]);

        $this->actingAs($admin)->post(route('admin.broken-images.fetch', $post->id), ['src' => 'https://sun9.userapi.com/a.jpg?size=1&type=album'])->assertSessionHas('status');
        $this->assertStringNotContainsString('userapi', $post->refresh()->body);

        $bad = UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;');
        $this->actingAs($admin)->post(route('admin.broken-images.upload', $post->id), ['src' => self::ONEDRIVE, 'file' => $bad])->assertSessionHasErrors();
        $this->assertStringContainsString('onedrive', $post->refresh()->body);

        $this->actingAs(User::factory()->create(['role' => 'user']))->get(route('admin.broken-images.index'))->assertForbidden();
    }
}
