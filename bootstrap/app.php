<?php

use App\Http\Controllers\PageController;
use App\Http\Middleware\BotThrottle;
use App\Http\Middleware\CanonicalHost;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\PerfWatch;
use App\Http\Middleware\ResolveCountry;
use App\Http\Middleware\SsoSession;
use App\Http\Middleware\TrailingSlash;
use App\Http\Middleware\Typography;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php', // A23 · /api/v1
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // A03 · Первым делом — проверка установки (см. App\Http\Middleware\EnsureInstalled)
        $middleware->prepend(EnsureInstalled::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class); // A591
        $middleware->prepend(PerfWatch::class); // A291 · первым: время и SQL всего показа → storage/logs/perf-*.log
        $middleware->prepend(BotThrottle::class); // A400 · краулер на адресе с фильтрами → потолок частоты, 429 до сессии и базы
        $middleware->prepend(CanonicalHost::class); // A317 · старый домен → 301 на APP_URL ещё до установки и замеров
        $middleware->append(\App\Http\Middleware\CountryPrefix::class); // A374 · /kz/deposits → /deposits со страной kz
        $middleware->append(TrailingSlash::class); // A44 · /адрес/ → один 301 (вместо .htaccess, который за nginx уводил на http)
        $middleware->redirectGuestsTo('/login');
        $middleware->validateCsrfTokens(except: ['ads/e', 'sso/backchannel']); // A51 · учёт показов: метки подписаны HMAC, сессия не нужна; A285 · события SSO подписаны RS256
        // A587 · Сессия помнит отпечаток пароля: сменили пароль — остальные устройства выходят. Без этого
        // Auth::logoutOtherDevices в настройках гасил только «запомнить меня», а открытые сессии жили дальше
        $middleware->authenticateSessions();
        // A21 · Текущая страна витрины (после расшифровки cookie)
        $middleware->web(append: [ResolveCountry::class, \App\Http\Middleware\GuestPageCache::class, Typography::class, SsoSession::class]); // A563 · кеш страниц гостей: после страны, до типографа (в кеше — готовый HTML) // A36 · неразрывные пробелы в HTML; A286 · отозванные SSO сессии
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A42 · 404 на существующем маршруте (например, /blog/старый-адрес) — пробуем редирект со старого адреса
        $exceptions->render(function (Throwable $e, Request $request) {
            $missing = $e instanceof NotFoundHttpException || $e instanceof ModelNotFoundException;

            return $missing && ! $request->is('api/*', 'admin/*') ? PageController::redirectFor($request) : null;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
