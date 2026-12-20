<?php

namespace App\Console\Commands;

use App\Support\Perf\QueryTally;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

/**
 * A292 · php artisan banq:perf — замер страниц витрины на живых данных, без браузера и сети:
 * время сборки, число SQL, самый частый повтор (N+1), запросы к схеме, вес HTML. Методология — docs/PERFORMANCE.md.
 * Считает тот же QueryTally, что журнал медленных показов и тесты бюджета.
 */
class PerfCommand extends Command
{
    protected $signature = 'banq:perf {uri?* : адреса, по умолчанию — ключевые страницы} {--runs=3 : повторов на адрес (в отчёте — медиана)} {--top : показать самые частые запросы}';

    protected $description = 'Замер страниц: время, SQL, повторы, вес HTML';

    /** Ключевые страницы витрины — те же, что в PerformanceBudgetTest. */
    public const PAGES = ['/', '/deposits', '/banks', '/cards', '/loans', '/blog', '/news', '/ratings', '/compare'];

    public function handle(Kernel $kernel): int
    {
        config(['banq.page_cache.ttl' => 0]); // A563 · меряем сборку страницы, а не выдачу готовой из кеша
        $uris = $this->argument('uri') ?: self::PAGES;
        $runs = max(1, (int) $this->option('runs'));
        $base = rtrim((string) config('app.url'), '/');
        $rows = [];

        foreach ($uris as $uri) {
            $times = [];
            $tally = null;
            $status = 0;
            $bytes = 0;
            for ($i = 0; $i < $runs; $i++) {
                // A555 · каждый показ — как новый запрос PHP-FPM: без памяти scoped-сервисов прошлого показа (Market, WidgetData…),
                // иначе второй показ мерил половину настоящих запросов (главная: 33 вместо 66)
                app()->forgetScopedInstances();
                $started = microtime(true);
                $request = Request::create($base.'/'.ltrim($uri, '/'));
                $response = $kernel->handle($request);
                $times[] = (microtime(true) - $started) * 1000;
                $kernel->terminate($request, $response);
                $tally = app()->bound(QueryTally::class) ? app(QueryTally::class) : new QueryTally;
                $status = $response->getStatusCode();
                $bytes = strlen((string) $response->getContent());
            }
            sort($times);
            $rows[] = [$uri, $status, (int) round($times[intdiv(count($times), 2)]), $tally->count(), $tally->ms(), $tally->maxRepeat(), $tally->schemaQueries(), round($bytes / 1024)];
            if ($this->option('top')) {
                foreach ($tally->top() as $t) {
                    $this->line("  {$t['n']}× {$t['ms']} мс  ".mb_substr($t['sql'], 0, 140));
                }
            }
        }

        $this->table(['Адрес', 'Код', 'Мс', 'SQL', 'SQL, мс', 'Повтор', 'Схема', 'HTML, КБ'], $rows);

        return self::SUCCESS;
    }
}
