<?php

namespace App\Http\Middleware;

use App\Support\CountryUrl;
use App\Support\Installation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A374 · /kz/deposits → маршрут /deposits со страной kz. Работает до маршрутизации (глобальный посредник):
 * путь запроса переписывается, страна кладётся в атрибут, её читает CurrentCountry. Служебные адреса не трогаем.
 */
class CountryPrefix
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Installation::isInstalled() || ! ($m = CountryUrl::match($request))) {
            return $next($request);
        }
        [$country, $rest] = $m;
        $query = $request->getQueryString();
        $request->server->set('REQUEST_URI', '/'.$rest.($query !== null ? '?'.$query : ''));
        (fn () => [$this->requestUri, $this->pathInfo, $this->baseUrl, $this->basePath] = [null, null, null, null])->call($request);
        $request->attributes->set(CountryUrl::ATTR, $country->slug);

        return $next($request);
    }
}
