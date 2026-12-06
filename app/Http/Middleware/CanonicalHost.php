<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A317 · Переезд на основной домен: запрос на старый адрес сайта (BANQ_HOST_ALIASES, например
 * bank.tsoy.in, www.tsoy.in) — один 301 на тот же путь и запрос, но на хост APP_URL.
 * Так старый поддомен перенаправляется без отдельного vhost и правил в панели: его корень и так смотрит сюда.
 * Список пуст — ничего не делаем: до переключения домена старый адрес остаётся рабочим.
 * Только GET/HEAD: POST на 301 браузеры и серверы превращают в GET или теряют тело.
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $aliases = (array) config('banq.host_aliases', []);
        $host = strtolower($request->getHost());
        if ($aliases === [] || ! $request->isMethodSafe() || ! in_array($host, $aliases, true)) {
            return $next($request);
        }
        $base = rtrim((string) config('app.url'), '/');
        $target = strtolower((string) parse_url($base, PHP_URL_HOST));
        if ($target === '' || $target === $host) {
            return $next($request); // APP_URL ещё старый — не уводим сайт сам на себя
        }

        return redirect()->away($base.$request->getRequestUri(), 301);
    }
}
