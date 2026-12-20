<?php

namespace App\Http\Middleware;

use App\Support\Perf\QueryTally;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * A291 · Журнал медленных показов на боевом: запрос дольше banq.perf.slow_ms или с числом SQL больше
 * banq.perf.slow_queries пишется в storage/logs/perf-ГГГГ-ММ-ДД.log с самыми частыми запросами.
 * Так деградация видна по журналу, а не по жалобе «грузится не весело». Методология — docs/PERFORMANCE.md.
 */
class PerfWatch
{
    public function handle(Request $request, Closure $next): Response
    {
        $started = microtime(true);
        $tally = new QueryTally;
        app()->instance(QueryTally::class, $tally); // запросы считает слушатель из AppServiceProvider

        $response = $next($request);

        $ms = (int) round((microtime(true) - $started) * 1000);
        $slowMs = (int) config('banq.perf.slow_ms');
        $slowQueries = (int) config('banq.perf.slow_queries');
        if (($slowMs > 0 && $ms >= $slowMs) || ($slowQueries > 0 && $tally->count() >= $slowQueries)) {
            Log::channel('perf')->warning($request->method().' '.$request->getRequestUri(), [
                'ms' => $ms,
                'queries' => $tally->count(),
                'sql_ms' => $tally->ms(),
                'max_repeat' => $tally->maxRepeat(),
                'top' => array_map(fn ($r) => $r['n'].'× '.mb_substr($r['sql'], 0, 160), $tally->top(3)),
            ]);
        }

        // A554 · Server-Timing: сборка PHP (запуск фреймворка, показ, SQL) видна в браузере — DevTools → Network → Timing
        // или performance.getEntriesByType('navigation')[0].serverTiming. Так скорость боевого меряется снаружи без SSH.
        $boot = defined('LARAVEL_START') ? max(0, (int) round(($started - LARAVEL_START) * 1000)) : 0;
        $response->headers->set('Server-Timing', sprintf('boot;dur=%d, app;dur=%d, db;dur=%d;desc="%d SQL"', $boot, $ms, (int) round($tally->ms()), $tally->count())
            .(($c = $request->attributes->get('page_cache')) ? ', cache;desc='.$c : ''), false); // A563 · hit — готовая страница из кеша

        return $response;
    }
}
