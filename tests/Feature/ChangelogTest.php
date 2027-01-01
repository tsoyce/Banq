<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Changelog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** A110 · Журнал изменений: файлы changelog/*.md, версия в подвале и админке, /changelog, «Сайт → Версии». */
class ChangelogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    /** Каждый файл в репозитории разбирается без ошибок — битый выпуск не дойдёт до main. */
    public function test_every_release_file_is_valid(): void
    {
        $files = glob(base_path('changelog').'/*.md');
        $this->assertNotEmpty($files);
        $versions = [];
        foreach ($files as $file) {
            $r = Changelog::parseOrFail($file);
            $this->assertNotSame('', $r['title']);
            $this->assertNotEmpty($r['kinds'], basename($file));
            $this->assertLessThanOrEqual(now()->addDay()->timestamp, $r['date']->timestamp, basename($file).': дата в будущем');
            $this->assertArrayNotHasKey($r['version'], $versions, basename($file).': версия уже занята '.($versions[$r['version']] ?? ''));
            $versions[$r['version']] = basename($file);
        }
    }

    public function test_version_is_the_latest_release_and_shown_in_footer(): void
    {
        $current = Changelog::current();
        $max = max(array_map(fn ($f) => (int) basename($f, '.md'), glob(base_path('changelog').'/*.md')));
        $this->assertSame($max, $current['number']);
        $this->assertSame($current['version'], banq_version());

        $this->get('/')->assertOk()
            ->assertSee('class="footer-ver', false)
            ->assertSee('href="'.route('changelog').'"', false)
            ->assertSee('v'.banq_version());
    }

    /** Кэш на сервере — файлы, объекты из него не восстанавливаются (serializable_classes = false). */
    public function test_releases_survive_file_cache(): void
    {
        config(['cache.default' => 'file']);
        \Illuminate\Support\Facades\Cache::flush();
        Changelog::releases();                                  // кладёт в кэш
        $again = Changelog::releases();                         // читает из кэша
        $this->assertInstanceOf(\Carbon\CarbonInterface::class, $again[0]['date']); // A614: было сравнение с текущим годом — тест сломался 1 января
        $this->assertSame(Changelog::current()['date']->toDateString(), $again[0]['date']->toDateString());
        \Illuminate\Support\Facades\Cache::flush();
    }

    public function test_public_page_lists_releases_with_kinds(): void
    {
        // A596 · коротко, старые — по кнопке
        $n = count(Changelog::releases());
        $short = $this->get('/changelog')->assertOk()->assertSee('v'.banq_version())->assertDontSee('id="v0-2"', false)
            ->assertSee('Показать остальные · '.($n - 12))->getContent();
        $this->assertSame(12, substr_count($short, 'class="cl-item"'));
        $this->get('/changelog?all=1')->assertOk()->assertDontSee('Показать остальные')
            ->assertSee('Что')->assertSee('текущая версия')
            ->assertSee('id="v0-2"', false)                       // первый выпуск
            ->assertSee('Первая версия портала')
            ->assertSee('class="cl-kind is-new"', false)
            ->assertSee('class="cl-kind is-fixed"', false)
            ->assertSeeInOrder(['v'.banq_version(), 'v0-31', 'v0-30', 'v0-2'], false);
    }

    public function test_counts_sum_all_releases(): void
    {
        $this->assertSame(['new' => 3, 'fixed' => 1], \App\Http\Controllers\ChangelogController::counts([
            ['kinds' => ['new' => 2]], ['kinds' => ['new' => 1, 'fixed' => 1]],
        ]));
    }

    public function test_parser_rejects_bad_files_and_renders_markdown_safely(): void
    {
        $dir = storage_path('framework/testing/changelog');
        File::ensureDirectoryExists($dir);
        File::cleanDirectory($dir);
        config(['banq.changelog.path' => $dir]);

        File::put("$dir/7.md", "---\ndate: 2026-11-29\ntitle: Тест\nsummary: \"Кратко: всё\"\nversion: 1.0\n---\n\n### Новое\n\n- Раз <script>alert(1)</script>\n- Два [ссылка](javascript:alert(1))\n\n### Исправлено\n\n- Три\n");
        $r = Changelog::parseOrFail("$dir/7.md");
        $this->assertSame('1.0', $r['version']);
        $this->assertSame('v1-0', $r['anchor']);
        $this->assertSame(['new' => 2, 'fixed' => 1], $r['kinds']);
        $this->assertStringNotContainsString('<script>', $r['html']);
        $this->assertStringNotContainsString('javascript:', $r['html']);
        $this->assertStringContainsString('<h3 class="cl-kind is-fixed">Исправлено</h3>', $r['html']);

        foreach ([
            'abc.md' => "---\ndate: 2026-11-29\ntitle: x\n---\n### Новое\n- a",                 // имя не номер
            '8.md' => "без front matter",
            '9.md' => "---\ntitle: x\n---\n### Новое\n- a",                                       // нет даты
            '10.md' => "---\ndate: 2026-11-29\ntitle: x\n---\n### Прочее\n- a",                   // чужой раздел
            '11.md' => "---\ndate: 2026-11-29\ntitle: x\n---\nпросто текст",                      // нет разделов
        ] as $name => $body) {
            File::put("$dir/$name", $body);
            try {
                Changelog::parseOrFail("$dir/$name");
                $this->fail("$name должен быть отклонён");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        // на сайте битые файлы пропускаются, хороший остаётся
        $this->assertSame(['1.0'], array_column(Changelog::releases(), 'version'));
        File::deleteDirectory($dir);
    }

    public function test_admin_versions_page_shows_deploy_info(): void
    {
        $sha = str_repeat('ab', 20);
        File::put(storage_path('app/release.json'), json_encode(['sha' => $sha, 'deployed_at' => '2026-11-29T03:00:00Z']));

        try {
            $page = $this->actingAs($this->admin())->get('/admin/changelog')->assertOk()
                ->assertSee('Версии')->assertSee('v'.banq_version())
                ->assertSee('github.com/tsoyce/Banq/pull/31', false);
            // без .git в рабочей копии верим release.json; с .git — его HEAD
            Changelog::gitHead() === null
                ? $page->assertSee(substr($sha, 0, 7))
                : $page->assertSee(substr(Changelog::gitHead(), 0, 7));

            $this->actingAs($this->admin())->get('/admin')->assertOk()->assertSee(route('admin.changelog'), false);
            $this->actingAs(User::factory()->create(['role' => 'user']))->get('/admin/changelog')->assertForbidden();
        } finally {
            File::delete(storage_path('app/release.json'));
        }
    }
}
