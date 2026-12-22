<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Card;
use App\Models\NewsItem;
use App\Models\NewsSource;
use App\Support\Media\RemoteCopies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A595 · Свои копии чужих картинок; A597 · canonical на карточках. */
class RemoteCopiesTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        \App\Models\CardTier::query()->update(['badge' => null]); // картинки уровней из миграций — чтобы считать только свои
        $this->root = sys_get_temp_dir().'/banq-remote-'.uniqid();
        $this->app->scoped(RemoteCopies::class, fn () => new RemoteCopies($this->root, $this->root.'/index.php'));
        $this->app->forgetScopedInstances();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function png(int $w, int $h): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    private function news(string $url, array $attrs = []): NewsItem
    {
        $s = NewsSource::query()->first() ?? NewsSource::create(['name' => 'Источник', 'url' => 'https://news.example/rss', 'kind' => 'rss']);

        return NewsItem::create($attrs + ['news_source_id' => $s->id, 'guid_hash' => hash('sha256', $url), 'title_hash' => hash('sha256', 't'.$url),
            'url' => 'https://news.example/1', 'title' => 'Новость '.$url, 'image_url' => $url, 'published_at' => now(), 'status' => 'published']);
    }

    private function run_(): array
    {
        $this->app->forgetScopedInstances();

        return app(RemoteCopies::class)->run();
    }

    public function test_foreign_pictures_are_copied_and_shown_from_own_site(): void
    {
        $good = 'https://news.example/a.png';
        $dead = 'https://news.example/dead.png';
        Http::fake([$good => Http::response($this->png(1600, 800), 200, ['Content-Type' => 'image/png']), '*' => Http::response('<html>нет</html>', 404)]);
        $item = $this->news($good);
        $this->news($dead);
        $this->news('https://news.example/hidden.png', ['status' => 'pending']);
        $this->news('/uploads/own.png');

        $this->get('/news')->assertOk()->assertSee('src="'.$good.'"', false);
        $r = $this->run_();
        $this->assertSame([1, 1, 0, 1], [$r['added'], $r['failed'], $r['removed'], $r['total']]);

        $src = app(RemoteCopies::class)->src($good);
        $this->assertMatchesRegularExpression('~^/uploads/remote/[0-9a-f]{20}\.webp$~', $src);
        $info = getimagesize($this->root.$src);
        $this->assertSame([960, 480, 'image/webp'], [$info[0], $info[1], $info['mime']]);
        $this->assertSame(127, (imagecolorat(imagecreatefromwebp($this->root.$src), 5, 5) >> 24) & 127, 'прозрачность сохраняется');
        $this->assertSame($good, $item->fresh()->image_url, 'адрес источника в базе не меняется');
        \Illuminate\Support\Facades\Cache::flush();
        $this->get('/news')->assertOk()->assertSee('src="'.$src.'"', false)->assertDontSee('src="'.$good.'"', false)->assertSee('src="'.$dead.'"', false);
        $this->assertSame([0, 0], array_values(array_intersect_key($this->run_(), ['added' => 1, 'failed' => 1])), 'повторно не качаем');

        // не вышло — ещё две попытки раз в сутки, потом не трогаем
        $fails = [];
        foreach ([1, 2, 3] as $day) {
            $this->travel(25)->hours();
            $fails[] = $this->run_()['failed'];
        }
        $this->assertSame([1, 1, 0], $fails);

        // новость устарела — копия убрана, на странице снова адрес источника
        $this->travel(61)->days();
        $this->assertSame(1, $this->run_()['removed']);
        $this->assertFileDoesNotExist($this->root.$src);
        $this->assertSame($good, app(RemoteCopies::class)->src($good));
    }

    /** A598 · Картинки каталога не ждут за сотнями новостей. */
    public function test_catalogue_pictures_go_before_news(): void
    {
        $asked = [];
        Http::fake(function ($request) use (&$asked) {
            $asked[] = $request->url();

            return Http::response('', 404);
        });
        $this->news('https://news.example/n.png');
        \App\Models\CardTier::query()->limit(1)->update(['badge' => 'https://cards.example/b.png']);
        $this->run_();
        $this->assertSame(['https://cards.example/b.png', 'https://news.example/n.png'], $asked);
    }

    public function test_redirect_into_private_network_is_refused(): void
    {
        $seen = null;
        Http::fake(function ($request, array $options) use (&$seen) {
            $seen = $options['allow_redirects']['on_redirect'] ?? null;

            return Http::response($this->png(10, 10), 200, ['Content-Type' => 'image/png']);
        });
        $this->assertNotNull(\App\Support\RemoteImage::fetch('https://news.example/a.png'));
        $this->expectExceptionMessage('внутреннюю сеть');
        $seen(null, null, 'http://169.254.169.254/latest');
    }

    public function test_product_pages_have_canonical_without_parameters(): void
    {
        $this->seed(\Database\Seeders\BankSeeder::class);
        $bank = Bank::query()->firstOrFail();
        $card = Card::create(['bank_id' => $bank->id, 'slug' => 'c-x', 'name' => 'Карта', 'kind' => 'debit']);
        foreach ([route('banks.show', $bank), route('cards.show', $card)] as $url) {
            $html = $this->get($url.'?utm_source=x')->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'rel="canonical"'));
            $this->assertStringContainsString('<link rel="canonical" href="'.$url.'">', $html);
        }
    }

    /** A594 · Панель сравнения не закрывает «Сохранить» в настройках кабинета. */
    public function test_compare_bar_is_absent_in_account_settings(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'user']));
        $this->get('/account/settings')->assertOk()->assertDontSee('class="compare-bar"', false);
        $this->get('/account/favorites')->assertOk()->assertSee('class="compare-bar"', false);
    }
}
