<?php

namespace Tests\Feature;

use App\Console\Commands\PerfCommand;
use App\Models\Bank;
use App\Models\Post;
use App\Models\PostSection;
use App\Models\Tag;
use App\Models\User;
use App\Services\Import\DepositImporter;
use App\Support\Perf\QueryTally;
use Database\Seeders\BankSeeder;
use Database\Seeders\PaymentSystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * A294 · Бюджет производительности ключевых страниц (docs/PERFORMANCE.md). Страница показывается дважды,
 * мерится второй показ — как на боевом с прогретым кешем. Для каждой: не больше N SQL, ни одного запроса
 * к схеме базы, ни один запрос не повторяется чаще MAX_REPEAT раз (так выглядит N+1).
 *
 * Бюджет — потолок с запасом над замером, а не цель: поднимать его можно только с записью в журнале,
 * почему странице нужно больше. Данные — справочник банков, вклады из Excel-образца, МПС и журнал.
 */
class PerformanceBudgetTest extends TestCase
{
    use RefreshDatabase;

    /** Самый частый запрос страницы — не больше стольких раз. */
    private const MAX_REPEAT = 8;

    /** Потолок SQL на второй показ (замер 06.12.2026: / 31, /deposits 11, /banks 4, /blog 26, банк 19, вклад 19, статья 23). */
    private const BUDGET = [
        '/' => 45,
        '/deposits' => 20,
        '/banks' => 10,
        '/cards' => 10,
        '/loans' => 10,
        '/blog' => 40,
        '/news' => 20,
        '/ratings' => 20,
        '/compare' => 10,
        'bank' => 30,
        'deposit' => 30,
        'post' => 35,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // файловый кеш, как на боевом: он сериализует значения, и промах из-за объекта в кеше виден в бюджете
        config(['cache.default' => 'file', 'cache.stores.file.path' => storage_path('framework/testing/cache-perf')]);
        Cache::flush();
        $this->markInstalled();
        (new BankSeeder)->run();
        (new PaymentSystemSeeder)->run();
        app(DepositImporter::class)->import(base_path('tests/fixtures/deposits-matrix.xlsx'), 'deposits.xlsx', sheets: ['Лист2']);

        $author = User::factory()->create(['role' => 'admin']);
        $tags = collect(['вклады', 'карты', 'ставки'])->map(fn ($t) => Tag::create(['name' => $t, 'slug' => 'tag-'.$t]));
        foreach (PostSection::query()->get() as $i => $section) {
            foreach ([1, 2] as $j) {
                $post = Post::create(['title' => "Материал {$i}-{$j}", 'slug' => "post-{$i}-{$j}", 'status' => 'published',
                    'published_at' => now()->subHours($i * 2 + $j), 'kind' => 'article', 'type' => 'post',
                    'section_id' => $section->id, 'author_id' => $author->id, 'body' => '<p>Текст материала.</p>']);
                $post->tags()->sync($tags->pluck('id'));
            }
        }
    }

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }

    /** @return array<string, string> имя бюджета → адрес */
    private function pages(): array
    {
        $pages = array_combine(PerfCommand::PAGES, PerfCommand::PAGES);
        $pages['bank'] = '/banks/'.Bank::query()->where('code', 'HSBK')->value('slug');
        $pages['deposit'] = '/deposits/'.\App\Models\DepositProduct::query()->value('slug');
        $pages['post'] = '/blog/post-0-1';

        return $pages;
    }

    private function measure(string $uri): QueryTally
    {
        $this->get($uri)->assertOk(); // прогрев кешей
        // A555 · второй показ — как новый процесс (TestCase::call сбрасывает scoped-сервисы): в счёт идёт только файловый кеш
        $this->get($uri)->assertOk();

        return app(QueryTally::class);
    }

    public function test_key_pages_fit_query_budget(): void
    {
        $this->assertSame(array_keys(self::BUDGET), array_keys($this->pages()), 'у каждой ключевой страницы свой бюджет');
        $report = [];
        $over = [];
        foreach ($this->pages() as $name => $uri) {
            $t = $this->measure($uri);
            $top = $t->top(1)[0] ?? ['n' => 0, 'sql' => ''];
            $report[] = sprintf('%-28s SQL %3d  повтор %2d  схема %d', $uri, $t->count(), $t->maxRepeat(), $t->schemaQueries());
            if ($t->count() > self::BUDGET[$name]) {
                $over[] = "$uri: {$t->count()} SQL при бюджете ".self::BUDGET[$name];
            }
            if ($t->maxRepeat() > self::MAX_REPEAT) {
                $over[] = "$uri: запрос повторяется {$top['n']} раз (N+1?): ".mb_substr($top['sql'], 0, 160);
            }
            if ($t->schemaQueries() > 0) {
                $over[] = "$uri: {$t->schemaQueries()} запросов к схеме базы (Schema::hasTable на горячем пути)";
            }
        }
        fwrite(STDERR, "\n".implode("\n", $report)."\n");

        $this->assertSame([], $over, implode("\n", $report));
    }

    public function test_slow_page_is_logged(): void
    {
        config(['banq.perf.slow_ms' => 0, 'banq.perf.slow_queries' => 1]);
        Log::shouldReceive('channel')->with('perf')->once()->andReturnSelf();
        Log::shouldReceive('warning')->once()->withArgs(fn ($msg, $ctx) => $msg === 'GET /deposits' && $ctx['queries'] >= 1 && isset($ctx['top']));

        $this->get('/deposits')->assertOk();
    }

    public function test_fast_page_is_not_logged(): void
    {
        config(['banq.perf.slow_ms' => 60_000, 'banq.perf.slow_queries' => 10_000]);
        Log::shouldReceive('channel')->with('perf')->never();

        $this->get('/deposits')->assertOk();
    }

    public function test_perf_command_reports_pages(): void
    {
        $this->artisan('banq:perf', ['uri' => ['/deposits'], '--runs' => 1])
            ->expectsOutputToContain('/deposits')
            ->assertSuccessful();
    }
}
