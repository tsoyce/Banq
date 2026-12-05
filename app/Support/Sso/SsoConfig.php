<?php

namespace App\Support\Sso;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * A282 · Реквизиты портала в SSO — одно место, где спрашивают «настроен ли вход» и «где секрет».
 * Если на эти два вопроса отвечают разные куски кода, однажды получится кнопка, которая на нажатие
 * говорит «вход не настроен» (integration.md §9).
 *
 * Хранение: client_id, секрет (зашифрован APP_KEY), название SSO и владелец установки — в settings
 * (их пишет ссылка установки, админка «Сайт → Вход через TSOY ID»); издатель и запасной вход — в .env.
 */
final class SsoConfig
{
    public static function issuer(): string
    {
        return (string) config('sso.issuer');
    }

    public static function clientId(): string
    {
        return (string) settings('sso.client_id', '');
    }

    public static function secret(): string
    {
        $stored = (string) settings('sso.client_secret', '');
        if ($stored === '') {
            return '';
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return ''; // сменили APP_KEY — секрет надо получить заново
        }
    }

    /** Вход через SSO можно показывать: есть всё, без чего /authorize и /token не ответят. */
    public static function ready(): bool
    {
        return self::issuer() !== '' && self::clientId() !== '' && self::secret() !== '';
    }

    /** Форма пароля доступна: SSO не настроен или запасной вход оставлен в .env. */
    public static function localLogin(): bool
    {
        return ! self::ready() || (bool) config('sso.local_login');
    }

    /** Имя установки на кнопке: человек знает «TSOY ID», а не «OpenID Connect». */
    public static function name(): string
    {
        return (string) settings('sso.app_name', '') ?: 'TSOY ID';
    }

    public static function redirectUri(): string
    {
        return url('/sso/callback');
    }

    public static function backchannelUri(): string
    {
        return url('/sso/backchannel');
    }

    public static function postLogoutUri(): string
    {
        return url('/');
    }

    /** Владелец установки — тот, кто открыл ссылку установки в SSO: {sub, login, email, name}. */
    public static function owner(): array
    {
        return (array) settings('sso.owner', []);
    }

    public static function profileUrl(): string
    {
        return self::issuer().'/profile';
    }
}
