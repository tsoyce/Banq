<?php

namespace App\Http\Middleware;

use App\Models\Post;
use App\Services\Ads\AdServer;
use App\Support\CurrentCountry;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * A563 · Кеш готовых страниц витрины для гостей.
 *
 * Замер 20.12.2026 на боевом: главная собирается ~0,5 с (52 SQL по ~4 мс на общем сервере + шаблоны), хотя для всех
 * гостей она одинакова. Здесь страница собирается раз в banq.page_cache.ttl секунд на страну, остальные гости
 * получают готовый HTML.
 *
 * Не кешируется: вошедший пользователь, адрес с параметрами (фильтры, страницы), не GET, ответ не 200 или не HTML,
 * сообщение в сессии (статус, ошибки формы), страница со своим объявлением (частота и учёт показов — на посетителя).
 * CSRF-токен в HTML заменяется меткой и на выдаче подставляется токен текущей сессии. Просмотр публикации
 * засчитывается и при выдаче из кеша (Post::countView). Любое сохранение или удаление модели меняет версию —
 * правки из админки видны сразу.
 */
class GuestPageCache
{
    public const VERSION = 'page_cache.v';

    /** Атрибут запроса: id публикации, просмотр которой надо засчитать и при выдаче из кеша. */
    public const VIEW = 'page_cache.view';

    private const TOKEN = '@@banq-csrf@@';

    /** Маршруты витрины, одинаковые для всех гостей. */
    public const ROUTES = [
        'home', 'author', 'changelog', 'page.fallback',
        'banks.index', 'banks.show', 'cards.index', 'cards.show', 'deposits.index', 'deposits.show',
        'loans.index', 'loans.show', 'packages.index', 'packages.show', 'payment-systems.index', 'payment-systems.show',
        'perks.index', 'perks.show', 'news.index', 'reviews.index',
        'blog.index', 'blog.category', 'blog.tag', 'blog.show',
        'ratings', 'ratings.author', 'ratings.author.show', 'ratings.people',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $ttl = (int) config('banq.page_cache.ttl');
        if ($ttl <= 0 || ! $this->cacheable($request)) {
            return $next($request);
        }

        $key = $this->key($request);
        $hit = Cache::get($key);
        if (is_array($hit) && isset($hit['html'])) {
            if ($hit['view'] ?? null) {
                Post::countView($request, (int) $hit['view']);
            }
            $request->attributes->set('page_cache', 'hit');

            return response(str_replace(self::TOKEN, $request->session()->token(), $hit['html']), 200, ['Content-Type' => $hit['type']]);
        }

        $response = $next($request);

        $type = (string) $response->headers->get('Content-Type');
        $html = $response->getContent();
        if ($response->getStatusCode() === 200 && str_contains($type, 'text/html') && is_string($html) && $html !== ''
            && app(AdServer::class)->signedOnPage() === 0 && ! $this->hasFlash($request)) {
            Cache::put($key, [
                'html' => str_replace($request->session()->token(), self::TOKEN, $html),
                'type' => $type,
                'view' => $request->attributes->get(self::VIEW),
            ], $ttl);
            $request->attributes->set('page_cache', 'miss');
        }

        return $response;
    }

    /** Сохранение или удаление любой модели: страницы из кеша больше не выдаются. */
    public static function bump(): void
    {
        if (! Cache::add(self::VERSION, 2, now()->addYear())) {
            Cache::increment(self::VERSION);
        }
    }

    private function cacheable(Request $request): bool
    {
        return $request->isMethod('GET')
            && $request->getQueryString() === null
            && $request->hasSession()
            && $request->route()?->named(...self::ROUTES)
            && $request->user() === null
            && ! $this->hasFlash($request);
    }

    private function hasFlash(Request $request): bool
    {
        $s = $request->session();

        // сообщения, которые шаблоны показывают из сессии: страница с ними — личная
        return $s->get('_flash.old', []) !== [] || $s->get('_flash.new', []) !== [] || $s->has(['errors']) || $s->has('status') || $s->has('review_status');
    }

    private function key(Request $request): string
    {
        return 'page.'.(int) Cache::get(self::VERSION, 1).'.'.(app(CurrentCountry::class)->id() ?? 0).'.'.sha1($request->getPathInfo());
    }
}
