<?php

namespace App\Support;

use App\Models\Country;
use Illuminate\Http\Request;

/**
 * A374 · Адреса витрины с префиксом страны: /kz/deposits, /uz/banks.
 * Префикс снимает App\Http\Middleware\CountryPrefix до маршрутизации — маршруты те же, страна берётся из адреса.
 * Разделы-каталоги (SCOPED) получают canonical на свой адрес страны и hreflang на соседние страны.
 * Внутренние ссылки остаются без префикса: страну помнит cookie (A21).
 */
class CountryUrl
{
    public const ATTR = 'country_prefix';

    /** Разделы, где содержимое зависит от страны: у них canonical и hreflang. '' — главная. */
    public const SCOPED = ['', 'deposits', 'banks', 'cards', 'loans', 'packages', 'ratings', 'news', 'perks'];

    /** Первые сегменты, которые префикс не получают (служебные адреса). */
    public const SKIP = ['admin', 'api', 'account', 'login', 'register', 'install', 'sso', 'ads', 'storage', 'build', 'up', 'bot', 'sitemap.xml', 'robots.txt', 'ads.txt', 'site.webmanifest'];

    /** Префикс в адресе запроса → [страна, путь без префикса]; иначе null. */
    public static function match(Request $request): ?array
    {
        if (! $request->isMethodSafe()) {
            return null;
        }
        $segments = explode('/', trim($request->getPathInfo(), '/'), 2);
        if (strlen($segments[0]) < 2 || in_array($segments[1] ?? '', self::SKIP, true) || in_array(explode('/', $segments[1] ?? '')[0], self::SKIP, true)) {
            return null;
        }
        $country = app(CurrentCountry::class)->all()->first(fn (Country $c) => $c->slug === strtolower($segments[0]));

        return $country ? [$country, $segments[1] ?? ''] : null;
    }

    /** Адрес раздела в стране: for($kz, 'deposits') → https://site/kz/deposits. */
    public static function for(Country $country, string $path = ''): string
    {
        $path = trim($path, '/');

        return url('/'.$country->slug.($path === '' ? '' : '/'.$path));
    }

    /** Текущий путь — раздел-каталог? */
    public static function scoped(?Request $request = null): bool
    {
        $request ??= request();

        return $request->isMethodSafe() && in_array(trim($request->getPathInfo(), '/'), self::SCOPED, true);
    }

    /**
     * canonical и hreflang для раздела-каталога, когда стран больше одной.
     *
     * @return array{canonical: string, alternates: list<array{lang: string, href: string}>}|null
     */
    public static function head(?Request $request = null): ?array
    {
        $request ??= request();
        $cc = app(CurrentCountry::class);
        if (! $cc->hasChoice() || ! self::scoped($request) || ! ($current = $cc->get())) {
            return null;
        }
        $path = trim($request->getPathInfo(), '/');
        $alternates = $cc->all()->map(fn (Country $c) => ['lang' => 'ru-'.$c->code, 'href' => self::for($c, $path)])->values()->all();
        $alternates[] = ['lang' => 'x-default', 'href' => url('/'.$path)];

        return ['canonical' => self::for($current, $path), 'alternates' => $alternates];
    }

    /** Ссылка переключателя страны: в разделе-каталоге — адрес страны, в остальных — ?country= (A21). */
    public static function switchTo(Country $country, ?Request $request = null): string
    {
        $request ??= request();
        $drop = ['country' => null, 'bank' => null, 'currency' => null, 'page' => null];
        if (! self::scoped($request)) {
            return $request->fullUrlWithQuery(['country' => $country->slug] + $drop);
        }
        $query = http_build_query(array_diff_key($request->query(), $drop));

        return self::for($country, $request->getPathInfo()).($query !== '' ? '?'.$query : '');
    }
}
