<?php

namespace App\Support\Sso;

use App\Models\User;
use App\Models\UserIdentity;
use App\Support\Profile\OidcClaims;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A284 · События SSO → сайт (integration.md §5). Приёмник ничего не гасит сам: помечает сессии
 * в sso_sessions отозванными, а выкидывает человека middleware SsoSession на следующем запросе.
 * Данные людей события не стирают — даже при «Убрать» и окончательном удалении: это решает
 * администратор сайта, а стёртое не вернуть.
 */
final class SsoEvents
{
    /** Причины отключения, которые снимает сам SSO (следующим событием или успешным входом). */
    public const DISABLING = ['user.blocked', 'user.deleted', 'access.revoked'];

    /** @return list<string> обработанные события */
    public static function handle(array $token): array
    {
        $sub = (string) ($token['sub'] ?? '');
        $done = [];
        foreach ((array) ($token['events'] ?? []) as $name => $data) {
            $data = (array) $data;
            $user = $sub !== '' ? self::user($sub) : null;
            match ($name) {
                'logout' => self::revoke($sub, (string) ($token['sid'] ?? '')),
                'user.blocked', 'access.revoked' => self::disable($user, $sub, $name),
                'user.deleted' => ($data['mode'] ?? '') === 'merged' && ! empty($data['merged_into'])
                    ? self::merge($sub, (string) $data['merged_into'])
                    : self::disable($user, $sub, $name),
                'user.restored' => self::enable($user, 'user.deleted'),
                'access.granted' => self::enable($user, 'access.revoked'),
                // A350: роль сменили в SSO — права на сайте меняются сразу, без перезахода
                'access.changed' => $user ? SsoUsers::applyRole($user, $data) : null,
                // A381: профиль сменили в TSOY ID — копия на сайте обновляется сразу (claims в событии с TSID 5.15)
                'user.updated' => $user ? SsoUsers::applyProfile($user, $data) : null,
                'test', 'http://schemas.openid.net/event/backchannel-logout' => null,
                default => Log::info('sso: необработанное событие', ['event' => $name]),
            };
            $done[] = (string) $name;
        }

        return $done;
    }

    private static function user(string $sub): ?User
    {
        return UserIdentity::where('provider', OidcClaims::TSOY_ID)->where('subject', $sub)->first()?->user;
    }

    /** sid — одна сессия; без sid — все сессии человека. */
    private static function revoke(string $sub, string $sid = ''): void
    {
        $q = DB::table('sso_sessions')->whereNull('revoked_at');
        if ($sid !== '') {
            $q->where('sid', $sid);
        } elseif ($sub !== '') {
            $q->where('subject', $sub);
        } else {
            return;
        }
        $q->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    private static function disable(?User $user, string $sub, string $reason): void
    {
        self::revoke($sub);
        $user?->forceFill(['disabled_at' => now(), 'disabled_reason' => $reason])->save();
    }

    private static function enable(?User $user, string $reason): void
    {
        if ($user && $user->disabled_reason === $reason) {
            $user->forceFill(['disabled_at' => null, 'disabled_reason' => null])->save();
        }
    }

    /** Аккаунты слили в SSO: записи сайта переезжают на новый sub, если он ещё ни за кем не числится. */
    private static function merge(string $from, string $to): void
    {
        self::revoke($from);
        $taken = UserIdentity::where('provider', OidcClaims::TSOY_ID)->where('subject', $to)->exists();
        if (! $taken) {
            UserIdentity::where('provider', OidcClaims::TSOY_ID)->where('subject', $from)->update(['subject' => $to]);
        }
    }
}
