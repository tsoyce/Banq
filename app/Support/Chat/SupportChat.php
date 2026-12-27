<?php

namespace App\Support\Chat;

use App\Models\User;
use App\Support\Profile\OidcClaims;
use App\Support\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * A603 · Чат поддержки: кнопка и окно чата Tajelo на витрине. Отвечают в Tajelo, раздел «Сайты».
 *
 * Код вставки и секрет берут в Tajelo → «Чаты для сайтов» и вписывают в админке «Сайт → Чат поддержки».
 * Вошедшего через TSOY ID сайт представляет чату подписанным билетом; секрет в браузер не уходит.
 */
final class SupportChat
{
    /** Билет живёт пять минут: окно сразу меняет его на свой пропуск. */
    private const TTL = 300;

    /** @return array{on: bool, src: string, key: string, color: string} */
    public static function config(): array
    {
        return [
            'on' => (bool) settings('chat.on', false),
            'src' => (string) settings('chat.src', ''),
            'key' => (string) settings('chat.key', ''),
            'color' => (string) settings('chat.color', ''),
        ];
    }

    public static function shown(): bool
    {
        $c = self::config();

        return $c['on'] && $c['src'] !== '' && $c['key'] !== '';
    }

    /**
     * A605 · Кому на странице открыты камера и микрофон: никому, а с чатом — его окну, в нём отвечают на звонок.
     * `self` нужен рядом: без него браузер не отдаёт право и рамке.
     */
    public static function permissions(): string
    {
        $allow = self::shown() && preg_match('~^https://[^/]+~', self::config()['src'], $m) ? '(self "'.$m[0].'")' : '()';

        return "camera=$allow, microphone=$allow, display-capture=$allow, geolocation=()";
    }

    public static function secret(): string
    {
        try {
            return ($stored = (string) settings('chat.secret', '')) === '' ? '' : Crypt::decryptString($stored);
        } catch (DecryptException) {
            return ''; // сменили APP_KEY — секрет надо вписать заново
        }
    }

    /** Адрес окна: его проверяет админка при сохранении. */
    public static function windowUrl(string $src, string $key): string
    {
        return preg_replace('~public/modules/.*$~', '', $src).'c/'.$key;
    }

    /**
     * Код вставки → адрес скрипта, ключ и цвет. Берутся только они: чужая разметка на страницы не попадает.
     *
     * @return array{src: string, key: string, color: string}|null
     */
    public static function parse(string $code): ?array
    {
        $attr = fn (string $name) => preg_match('~\s'.$name.'\s*=\s*["\']([^"\']+)["\']~i', $code, $m) ? html_entity_decode($m[1]) : '';
        $src = $attr('src');
        $key = $attr('data-chat');
        if (! preg_match('~^https://[a-z0-9.-]+(:\d+)?/[^\s"\'<>]*public/modules/sitechat/chat\.js(\?[^\s"\'<>]*)?$~i', $src) || ! preg_match('/^[0-9a-f]{18}$/', $key)) {
            return null;
        }
        $color = $attr('data-color');

        return ['src' => $src, 'key' => $key, 'color' => preg_match('/^#[0-9a-f]{6}$/i', $color) ? strtolower($color) : ''];
    }

    /** Код вставки, каким его показывает админка. */
    public static function code(): string
    {
        $c = self::config();

        return $c['key'] === '' ? '' : '<script src="'.$c['src'].'" data-chat="'.$c['key'].'"'.($c['color'] !== '' ? ' data-color="'.$c['color'].'"' : '').' defer></script>';
    }

    public static function save(Settings $settings, array $parsed, ?string $secret, bool $on): void
    {
        $set = ['chat.on' => $on, 'chat.src' => $parsed['src'], 'chat.key' => $parsed['key'], 'chat.color' => $parsed['color']];
        if ($secret !== null) {
            $set['chat.secret'] = Crypt::encryptString($secret);
        }
        $settings->set($set, 'chat');
    }

    /** Билет для человека TSOY ID. Аккаунт без TSOY ID пишет гостем: назвать его чату нечем. */
    public static function ticket(User $user): ?string
    {
        $secret = self::secret();
        $sub = $secret === '' ? null : $user->identities()->where('provider', OidcClaims::TSOY_ID)->value('subject');
        if (! $sub) {
            return null;
        }
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $head = $b64('{"alg":"HS256","typ":"JWT"}').'.'.$b64(json_encode([
            'aud' => self::config()['key'],
            'sub' => (string) $sub,
            'name' => (string) $user->name,
            'email' => (string) $user->email,
            // A604: для карточки собеседника в Tajelo
            'username' => (string) $user->username,
            'picture' => (string) $user->avatarUrl(),
            'profile' => $user->is_public && $user->username ? route('profile.show', $user->username) : '',
            'exp' => now()->getTimestamp() + self::TTL,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

        return $head.'.'.$b64(hash_hmac('sha256', $head, $secret, true));
    }
}
