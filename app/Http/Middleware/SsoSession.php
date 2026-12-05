<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * A286 · Выкинуть того, кого выключил SSO: учётная запись отключена событием (блокировка, удаление,
 * закрытый доступ) или эту сессию отозвал «выход везде». Запрос к sso_sessions — только для сессий,
 * открытых через SSO.
 */
class SsoSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $request->hasSession()) {
            $revoked = $user->disabled_at !== null || ($request->session()->has('sso')
                && DB::table('sso_sessions')->where('session_id', $request->session()->getId())->whereNotNull('revoked_at')->exists());
            if ($revoked) {
                DB::table('sso_sessions')->where('session_id', $request->session()->getId())->delete();
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $request->expectsJson()
                    ? response()->json(['message' => 'Сессия закрыта'], 401)
                    : redirect()->route('login')->withErrors(['email' => $user->disabled_at ? 'Доступ к аккаунту закрыт.' : 'Вы вышли на всех устройствах.']);
            }
        }

        return $next($request);
    }
}
