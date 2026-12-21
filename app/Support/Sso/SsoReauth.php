<?php

namespace App\Support\Sso;

use App\Models\User;
use App\Support\Profile\OidcClaims;
use Illuminate\Http\Request;

/**
 * A583 · Подтверждение через TSOY ID вместо пароля сайта.
 * Кто пришёл только через TSOY ID, получил случайный пароль (SsoUsers::resolve) и не мог сменить почту,
 * задать пароль или удалить аккаунт: формы просили текущий пароль. Теперь такой человек проходит вход
 * в TSOY ID заново (max_age=0 — сервер переспрашивает прямо сейчас), и десять минут пароль сайта не нужен.
 */
final class SsoReauth
{
    public const KEY = 'sso.reauth_at';

    /** Сколько секунд действует подтверждение. */
    public const TTL = 600;

    public static function linked(User $user): bool
    {
        return $user->identities()->where('provider', OidcClaims::TSOY_ID)->exists();
    }

    public static function fresh(Request $request): bool
    {
        $at = (int) $request->session()->get(self::KEY, 0);

        return $at > 0 && now()->getTimestamp() - $at <= self::TTL;
    }

    public static function mark(Request $request): void
    {
        $request->session()->put(self::KEY, now()->getTimestamp());
    }

    /** Правило для поля «Текущий пароль»: после подтверждения через TSOY ID — не нужно. */
    public static function passwordRule(Request $request): array
    {
        return self::fresh($request) ? ['nullable'] : ['required', 'current_password'];
    }
}
