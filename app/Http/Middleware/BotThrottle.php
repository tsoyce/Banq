<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * A400 · Краулеры на адресах с фильтрами. Замер 11.12.2026: 65 % всех запросов к сайту — GPTBot с одного адреса,
 * ещё ~30 тыс. в сутки — meta-externalagent и Amazonbot; 108 тыс. из 128 тыс. показов за сутки — /banks?can[]=…&sort=…
 * Перестановки фильтров дают десятки тысяч разных адресов, каждый — 1–3 с и два десятка SQL; пул PHP-FPM общий
 * на все сайты и падал. robots.txt (A401) бот перечитывает не сразу, поэтому здесь — потолок частоты:
 * бот на адресе с параметрами, кроме ?page=, получает 429 после banq.bots.per_minute показов в минуту с адреса.
 * Посетители (без «bot» в User-Agent) не ограничиваются. Ответ 429 — до сессии, базы и шаблонов.
 */
class BotThrottle
{
    public const PATTERN = '/bot\b|bot\/|crawl|spider|slurp|externalagent|facebookexternalhit|bytespider|petalbot|semrush|ahrefs|dataforseo|scrapy|python-requests|go-http-client/i';

    public function handle(Request $request, Closure $next): Response
    {
        $limit = (int) config('banq.bots.per_minute', 20);
        if ($limit > 0 && self::isBotFilter($request)) {
            $key = 'bots:'.$request->ip();
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                return response('Too Many Requests', 429, [
                    'Retry-After' => (string) max(1, RateLimiter::availableIn($key)),
                    'Content-Type' => 'text/plain; charset=UTF-8',
                    'X-Robots-Tag' => 'noindex',
                ]);
            }
            RateLimiter::hit($key, 60);
        }

        return $next($request);
    }

    /** Бот (по User-Agent) на адресе с параметрами, кроме номера страницы. */
    public static function isBotFilter(Request $request): bool
    {
        if (! $request->isMethodSafe() || ! self::hasFilters($request)) {
            return false;
        }

        return (bool) preg_match(self::PATTERN, (string) $request->userAgent());
    }

    /** В адресе есть параметры, кроме ?page= — такой показ не индексируется (A401). */
    public static function hasFilters(Request $request): bool
    {
        return array_diff(array_keys($request->query()), ['page']) !== [];
    }
}
