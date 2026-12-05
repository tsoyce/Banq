<?php

namespace App\Support\Sso;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * A282 · Разговор с SSO по OpenID Connect: адрес входа, обмен кода на токены, проверка подписи
 * RS256 по ключам SSO, проверка секрета и обмен билета установки. Без сторонних пакетов:
 * SSO подписывает только RS256, и разбор JWK в PEM — сорок строк.
 */
final class SsoClient
{
    public const JWKS_CACHE = 'sso.jwks';

    /** @param  array<string, string>  $extra */
    public function authorizeUrl(string $state, string $nonce, string $verifier, array $extra = []): string
    {
        return SsoConfig::issuer().'/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => SsoConfig::clientId(),
            'redirect_uri' => SsoConfig::redirectUri(),
            'scope' => config('sso.scopes'),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => self::b64url(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
        ] + $extra, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Код → токены → проверенные claims id_token (плюс userinfo поверх, если отдал).
     *
     * @return array{claims: array, id_token: string}
     */
    public function exchange(string $code, string $verifier, string $nonce): array
    {
        $res = Http::asForm()->timeout(10)->acceptJson()->post(SsoConfig::issuer().'/token', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => SsoConfig::redirectUri(),
            'client_id' => SsoConfig::clientId(),
            'client_secret' => SsoConfig::secret(),
            'code_verifier' => $verifier,
        ]);
        $body = (array) $res->json();
        if (! $res->successful() || empty($body['id_token'])) {
            throw new RuntimeException('token: '.($body['error'] ?? 'HTTP '.$res->status()));
        }

        $claims = $this->verify((string) $body['id_token']);
        if (! hash_equals($nonce, (string) ($claims['nonce'] ?? ''))) {
            throw new RuntimeException('nonce не совпал');
        }

        // id_token короткий; полный профиль (адрес, телефон) — в userinfo. Не ответил — хватит id_token.
        if (! empty($body['access_token'])) {
            try {
                $info = Http::withToken((string) $body['access_token'])->timeout(5)->acceptJson()->get(SsoConfig::issuer().'/userinfo');
                if ($info->successful() && (string) ($info->json('sub') ?? '') === (string) $claims['sub']) {
                    $claims = array_merge((array) $info->json(), $claims);
                }
            } catch (\Throwable) {
            }
        }

        return ['claims' => $claims, 'id_token' => (string) $body['id_token']];
    }

    /**
     * Подпись RS256 ключом SSO по kid, iss, aud, exp. nonce сверяет вызывающий (у событий его нет).
     *
     * @return array<string, mixed>
     */
    public function verify(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new RuntimeException('токен не JWT');
        }
        [$h, $p, $s] = $parts;
        $header = json_decode(self::b64urlDecode($h), true);
        $claims = json_decode(self::b64urlDecode($p), true);
        if (! is_array($header) || ! is_array($claims) || ($header['alg'] ?? '') !== 'RS256') {
            throw new RuntimeException('токен не RS256');
        }

        $kid = (string) ($header['kid'] ?? '');
        $pem = $this->keyPem($kid) ?? $this->keyPem($kid, refresh: true); // SSO сменил ключ — перечитать один раз
        if ($pem === null || openssl_verify("$h.$p", self::b64urlDecode($s), $pem, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('подпись не сошлась');
        }

        $leeway = (int) config('sso.leeway');
        $aud = (array) ($claims['aud'] ?? []);
        if (($claims['iss'] ?? '') !== SsoConfig::issuer()) {
            throw new RuntimeException('чужой издатель');
        }
        if (! in_array(SsoConfig::clientId(), $aud, true)) {
            throw new RuntimeException('токен выдан не нам');
        }
        if (isset($claims['exp']) && (int) $claims['exp'] + $leeway < time()) {
            throw new RuntimeException('токен просрочен — проверь часы сервера');
        }
        if (empty($claims['sub']) && empty($claims['events'])) {
            throw new RuntimeException('в токене нет sub');
        }

        return $claims;
    }

    /**
     * Принимает ли SSO секрет: заведомо негодный код на /token. invalid_client — секрет не тот,
     * любая другая ошибка — секрет принят. Так секрет проверяется до сохранения.
     *
     * @return array{0: ?bool, 1: string}
     */
    public function probeSecret(string $clientId, string $secret): array
    {
        try {
            $res = Http::asForm()->timeout(10)->acceptJson()->post(SsoConfig::issuer().'/token', [
                'grant_type' => 'authorization_code', 'code' => 'banq-probe', 'redirect_uri' => SsoConfig::redirectUri(),
                'code_verifier' => str_repeat('p', 43), 'client_id' => $clientId, 'client_secret' => $secret,
            ]);
        } catch (\Throwable) {
            return [null, 'SSO не ответил'];
        }
        $error = (string) ($res->json('error') ?? '');

        return match (true) {
            $error === 'invalid_client' => [false, 'SSO не принял client_id или секрет'],
            $error !== '' => [true, 'SSO принимает секрет'],
            default => [null, 'SSO ответил '.$res->status().' без кода ошибки'],
        };
    }

    /**
     * Билет из ссылки установки → реквизиты портала. Билет одноразовый, при обмене SSO перевыпускает секрет.
     *
     * @return array<string, mixed>
     */
    public function redeem(string $ticket): array
    {
        $res = Http::asForm()->timeout(15)->acceptJson()->post(SsoConfig::issuer().'/portal/bootstrap', ['ticket' => $ticket]);
        $body = (array) $res->json();
        if (! $res->successful() || empty($body['ok'])) {
            throw new RuntimeException((string) ($body['error'] ?? 'SSO ответил '.$res->status()));
        }

        return $body;
    }

    /** Проверка связи для админки: ключи подписи и часы. @return array{0: bool, 1: string} */
    public function checkKeys(): array
    {
        try {
            $res = Http::timeout(8)->acceptJson()->get(SsoConfig::issuer().'/jwks.json');
        } catch (\Throwable) {
            return [false, 'SSO не ответил'];
        }
        $n = count((array) $res->json('keys'));
        $drift = ($date = $res->header('Date')) ? abs(time() - strtotime($date)) : null;
        if (! $res->successful() || $n === 0) {
            return [false, 'нет ключей подписи (HTTP '.$res->status().')'];
        }
        if ($drift !== null && $drift > 60) {
            return [false, "часы расходятся на {$drift} с — токены будут «просрочены»"];
        }

        return [true, $n.' '.trans_choice('ключ|ключа|ключей', $n).($drift !== null ? " · часы сходятся ({$drift} с)" : '')];
    }

    private function keyPem(string $kid, bool $refresh = false): ?string
    {
        if ($refresh) {
            Cache::forget(self::JWKS_CACHE);
        }
        $keys = Cache::remember(self::JWKS_CACHE, (int) config('sso.jwks_ttl'), function () {
            $res = Http::timeout(8)->acceptJson()->get(SsoConfig::issuer().'/jwks.json');

            return $res->successful() ? array_values((array) $res->json('keys')) : [];
        });
        foreach ($keys as $jwk) {
            if (($jwk['kty'] ?? '') === 'RSA' && ($kid === '' || ($jwk['kid'] ?? '') === $kid) && isset($jwk['n'], $jwk['e'])) {
                return self::rsaPem(self::b64urlDecode($jwk['n']), self::b64urlDecode($jwk['e']));
            }
        }

        return null;
    }

    /** JWK (n, e) → PEM SubjectPublicKeyInfo. */
    private static function rsaPem(string $n, string $e): string
    {
        $int = fn (string $b) => self::der(0x02, (ord($b[0]) > 0x7F ? "\0" : '').$b);
        $rsa = self::der(0x30, $int($n).$int($e));
        $algo = self::der(0x30, self::der(0x06, "\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01").self::der(0x05, ''));
        $spki = self::der(0x30, $algo.self::der(0x03, "\0".$rsa));

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n").'-----END PUBLIC KEY-----';
    }

    private static function der(int $tag, string $content): string
    {
        $len = strlen($content);
        if ($len < 0x80) {
            return chr($tag).chr($len).$content;
        }
        $bytes = ltrim(pack('N', $len), "\0");

        return chr($tag).chr(0x80 | strlen($bytes)).$bytes.$content;
    }

    public static function b64url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function b64urlDecode(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/').str_repeat('=', (4 - strlen($s) % 4) % 4));
    }
}
