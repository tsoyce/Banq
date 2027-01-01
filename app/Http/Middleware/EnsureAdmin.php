<?php

namespace App\Http\Middleware;

use App\Support\StaffAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A09 · Доступ в /admin. A621: модератору — отзывы и комментарии, тестеру — просмотр (App\Support\StaffAccess). */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless((bool) $user?->worksInAdmin(), 403);

        $route = (string) $request->route()?->getName();
        $reading = $request->isMethodSafe();
        $resource = str_starts_with($route, 'admin.resource.') ? (string) $request->route('key') : null;
        if (StaffAccess::allows($user->role, $route, $reading, $resource)) {
            return $next($request);
        }
        if ($user->role === 'moderator' && $route === 'admin.dashboard') {
            return redirect(StaffAccess::home($user));
        }
        // Тестер нажал «Сохранить»: возвращаем на ту же страницу с пояснением, а не на голую ошибку
        if ($user->role === 'tester' && ! $reading && str_starts_with($route, 'admin.') && ! $request->expectsJson()) {
            return back()->withInput($request->except(['password', '_token', '_method']))
                ->withErrors(['bulk' => 'Ничего не изменилось: тестер смотрит админку, но не сохраняет.']);
        }
        abort(403, $user->role === 'tester' ? 'Тестер смотрит админку, но не сохраняет и не видит ключей.' : 'Этот раздел модератору закрыт.');
    }
}
