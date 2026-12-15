<?php

namespace App\Support\Mail;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Crypt;

/**
 * A460 · Почта сайта — одно место, где решают, через что уходят письма.
 * Сервис выбирают в админке «Сайт → Почта», ключ хранится зашифрованным (APP_KEY) в settings.
 * Пустой выбор — как раньше, всё из .env (MAIL_*). Все сервисы — по SMTP на 587:
 * без новых пакетов, а 25-й порт хостинг закрыл (см. docs/MAIL.md).
 */
final class MailSetup
{
    /** Готовые сервисы: адрес и логин SMTP. login null — логин вводят сами (у Brevo он у каждого свой). */
    public const PROVIDERS = [
        'resend' => ['label' => 'Resend', 'host' => 'smtp.resend.com', 'port' => 587, 'login' => 'resend', 'site' => 'https://resend.com'],
        'brevo' => ['label' => 'Brevo', 'host' => 'smtp-relay.brevo.com', 'port' => 587, 'login' => null, 'site' => 'https://www.brevo.com'],
        'smtp' => ['label' => 'Свой SMTP', 'host' => null, 'port' => 587, 'login' => null, 'site' => null],
    ];

    public static function provider(): string
    {
        $p = (string) settings('mail.provider', '');

        return isset(self::PROVIDERS[$p]) ? $p : '';
    }

    public static function key(): string
    {
        $stored = (string) settings('mail.key', '');
        if ($stored === '') {
            return '';
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return ''; // сменили APP_KEY — ключ надо ввести заново
        }
    }

    /** SMTP для выбранного сервиса: [host, port, login]. */
    public static function server(): array
    {
        $p = self::PROVIDERS[self::provider()] ?? null;
        if ($p === null) {
            return [null, null, null];
        }

        return [
            $p['host'] ?? ((string) settings('mail.host', '') ?: null),
            (int) (settings('mail.port') ?: $p['port']),
            $p['login'] ?? ((string) settings('mail.login', '') ?: null),
        ];
    }

    /** Сервис выбран и заполнен — письма пойдут через него, а не по .env. */
    public static function ready(): bool
    {
        [$host, , $login] = self::server();

        return $host !== null && $login !== null && self::key() !== '';
    }

    /**
     * Переписать config('mail.*') из админки. Вызывается при первом обращении к почте (AppServiceProvider),
     * поэтому витрина, которая писем не шлёт, за это ничего не платит.
     */
    public static function apply(): void
    {
        $from = trim((string) settings('mail.from_address', ''));
        if ($from !== '') {
            config(['mail.from.address' => $from]);
        }
        $name = trim((string) settings('mail.from_name', ''));
        if ($name !== '') {
            config(['mail.from.name' => $name]);
        }
        if (! self::ready()) {
            return;
        }
        [$host, $port, $login] = self::server();
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.scheme' => $port === 465 ? 'smtps' : 'smtp', // 587 — STARTTLS сам
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.host' => $host,
            'mail.mailers.smtp.port' => $port,
            'mail.mailers.smtp.username' => $login,
            'mail.mailers.smtp.password' => self::key(),
            'mail.mailers.smtp.timeout' => 15,
        ]);
    }

    /** После сохранения в админке: тот же запрос шлёт тестовое письмо уже по новым настройкам. */
    public static function reload(): void
    {
        self::apply();
        $manager = app('mail.manager');
        if ($manager instanceof MailManager) {
            $manager->purge('smtp');
            $manager->purge(config('mail.default'));
        }
    }

    /** Как письма уходят сейчас — для админки. */
    public static function describe(): string
    {
        if (self::ready()) {
            return self::PROVIDERS[self::provider()]['label'];
        }

        return match ((string) config('mail.default')) {
            'log' => 'никуда (в журнал)',
            'array' => 'никуда (тесты)',
            'sendmail' => 'sendmail сервера',
            'smtp' => 'SMTP из .env: '.config('mail.mailers.smtp.host'),
            default => (string) config('mail.default'),
        };
    }

    /** Ключ на экране — только хвост. */
    public static function maskedKey(): string
    {
        $k = self::key();

        return $k === '' ? '' : '••••'.substr($k, -4);
    }
}
