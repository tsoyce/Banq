<?php

namespace App\Http\Middleware;

use App\Support\Chat\SupportChat;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A591 · Защитные заголовки страниц: тип не угадывать, сайт не открывать в чужом фрейме, полный адрес страницы чужим
 * сайтам не отдавать. Политики для скриптов (CSP) здесь нет: код рекламы и счётчиков вставляют из админки.
 * Файлы, которые Apache отдаёт сам, — public/.htaccess.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        foreach ([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => SupportChat::permissions(), // A605
        ] as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }
        if (! headers_sent()) {
            header_remove('X-Powered-By'); // версия PHP наружу не нужна
        }

        return $response;
    }
}
