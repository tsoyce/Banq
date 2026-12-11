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
        // A392 · ready() теперь спрашивают у каждой ссылки «Войти» на странице — расшифровка один раз на шифротекст
        static $plain = [];
        try {
            return $plain[$stored] ??= Crypt::decryptString($stored);
        } catch (DecryptException) {
            return ''; // сменили APP_KEY — секрет надо получить заново
        }
    }

    /** Вход через SSO можно показывать: есть всё, без чего /authorize и /token не ответят. */
    public static function ready(): bool
    {
        return self::issuer() !== '' && self::clientId() !== '' && self::secret() !== '';
    }

    /**
     * Форма пароля доступна всем: SSO не настроен, или её разрешают и .env, и тумблер в админке (A392).
     * .env — потолок: SSO_LOCAL_LOGIN=false закрывает форму, что бы ни стояло в админке.
     */
    public static function localLogin(): bool
    {
        return ! self::ready() || (self::localAllowed() && (bool) settings('sso.local_form', true));
    }

    /** A392 · .env разрешает вход по паролю — от этого зависит и аварийный вход сотрудников /login/staff. */
    public static function localAllowed(): bool
    {
        return (bool) config('sso.local_login');
    }

    /** A392 · Куда ведут «Войти»: форма выключена — сразу в SSO, без промежуточной страницы. */
    public static function loginUrl(?string $to = null): string
    {
        $q = $to !== null && $to !== '' ? ['to' => $to] : [];

        return self::localLogin() ? route('login', $q) : route('sso.login', $q);
    }

    /** A392 · «Регистрация»: без своей формы аккаунт заводит SSO — его экран входа предлагает и регистрацию. */
    public static function registerUrl(?string $to = null): string
    {
        return self::localLogin() ? route('register') : self::loginUrl($to);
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
