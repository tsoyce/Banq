<?php

namespace App\Http\Middleware;

use App\Models\Post;
use App\Services\Ads\AdServer;
use App\Support\CurrentCountry;
use Closure;
use Illuminate\Database\Eloquent\Model;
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
 * засчитывается и при выдаче из кеша (Post::countView). Сохранение или удаление модели меняет версию — правки из
 * админки видны сразу.
 *
 * A584 · Версия и отпечаток сборки лежат внутри записи, а не в ключе: у адреса один файл, новая версия перезаписывает
 * прежнюю. Раньше каждая версия заводила новый набор файлов, и старые не удалялись никогда. Отпечаток сборки — чтобы
 * после выкладки не отдать страницу со ссылкой на уже удалённый CSS. Модели из SILENT версию не меняют.
 *
 * A598 · Плюс время release.json — его deploy.sh пишет последним. Страница, собранная посреди выкладки (новые стили,
 * старый код), раньше жила до конца своего срока.
 */
class GuestPageCache
{
    public const VERSION = 'page_cache.v';

    /** Атрибут запроса: id публикации, просмотр которой надо засчитать и при выдаче из кеша. */
    public const VIEW = 'page_cache.view';

    /**
     * A584 · Чего гость на странице не видит. true — вся модель, список — только эти колонки: опрос источника новостей
     * пишет отметки каждые несколько минут и без новых материалов кеш сбрасывать не должен.
     */
    private const SILENT = [
        \App\Models\NewsSource::class => ['etag', 'last_modified', 'fails', 'last_error', 'last_status', 'last_new', 'last_fetched_at', 'updated_at'],
        \App\Models\User::class => ['remember_token', 'password', 'claims_synced_at', 'updated_at'],
        \App\Models\HarvestSource::class => true,
        \App\Models\Harvest::class => true,
        \App\Models\Import::class => true,
        \App\Models\DataChange::class => true,
        \App\Models\ApiToken::class => true,
        \App\Models\UserIdentity::class => true,
        \App\Models\SavedComparison::class => true,
        \App\Models\Favorite::class => true,
    ];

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
        $stamp = $this->stamp(); // до сборки: правка во время сборки сделает запись устаревшей
        $hit = Cache::get($key);
        if (is_array($hit) && isset($hit['html']) && ($hit['stamp'] ?? null) === $stamp) {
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
                'stamp' => $stamp,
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

    /** A584 · Слушатель eloquent.saved и eloquent.deleted: сбрасывать, только если меняется видимое на сайте. */
    public static function modelChanged(Model $model, bool $deleted = false): void
    {
        $silent = self::SILENT[$model::class] ?? [];
        if ($silent === true) {
            return;
        }
        // saved приходит до syncOriginal — getDirty() ещё хранит изменённое; без изменений связи могли смениться рядом
        $dirty = array_keys($model->getDirty());
        if (! $deleted && $silent && array_diff($dirty, $silent) === []) {
            return;
        }
        self::bump();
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
        return 'page.'.(app(CurrentCountry::class)->id() ?? 0).'.'.sha1($request->getPathInfo());
    }

    private function stamp(): string
    {
        return (int) Cache::get(self::VERSION, 1).'.'.(int) @filemtime(public_path('build/manifest.json'))
            .'.'.(int) @filemtime(storage_path('app/release.json'));
    }
}
