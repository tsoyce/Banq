<?php

namespace App\Support\Sso;

use App\Http\Controllers\Account\SettingsController;
use App\Models\User;
use App\Support\Profile\OidcClaims;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * A380 · Аватар из TSOY ID — своя копия, а не ссылка на SSO при каждом показе.
 *
 * Профиль один, и он в TSOY ID; сайт держит копию и обновляет её при входе и по событию user.updated.
 * Картинку качаем, только когда сменился адрес picture: TSID меняет ?v= вместе с картинкой, а имя
 * файла здесь — от хеша адреса, так что «тот же адрес» = «файл уже есть», без запросов.
 * Фото, загруженное человеком на сайте, SSO не перетирает (claim_sources['avatar'] — не tsoy-id).
 */
final class SsoAvatar
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    private const TYPES = ['image/webp' => 'webp', 'image/png' => 'png', 'image/jpeg' => 'jpg'];

    /** $claims — claims входа или события; picture нет — картинку от SSO снимаем. Сохраняет модель сам. */
    public static function sync(User $user, array $claims): void
    {
        $sources = $user->claim_sources ?? [];
        $ours = ($sources['avatar'] ?? null) === OidcClaims::TSOY_ID;
        if (! $ours && filled($user->avatar)) {
            return; // фото человек поставил сам
        }
        $url = is_string($claims['picture'] ?? null) ? trim($claims['picture']) : '';
        if ($url === '') {
            if ($ours) {
                self::drop($user);
                unset($sources['avatar']);
                $user->forceFill(['avatar' => null, 'claim_sources' => $sources])->save();
            }

            return;
        }
        if (! self::fromIssuer($url)) {
            return; // картинку берём только у своего SSO: адрес пришёл подписанным, но чужой хост — не наш склад
        }
        $stem = SettingsController::AVATAR_DIR.'/'.$user->id.'-sso-'.substr(md5($url), 0, 10).'.';
        if ($ours && is_string($user->avatar) && str_starts_with($user->avatar, $stem)) {
            return; // адрес тот же — копия свежая
        }

        try {
            $r = Http::timeout(5)->get($url);
        } catch (\Throwable $e) {
            Log::info('sso: аватар не скачался', ['err' => $e->getMessage()]);

            return; // не вышло — останется прежний, попробуем при следующем входе
        }
        $type = strtolower(trim(explode(';', (string) $r->header('Content-Type'))[0]));
        $body = $r->body();
        if (! $r->successful() || ! isset(self::TYPES[$type]) || $body === '' || strlen($body) > self::MAX_BYTES || @getimagesizefromstring($body) === false) {
            return;
        }

        self::drop($user);
        $path = $stem.self::TYPES[$type];
        File::ensureDirectoryExists(public_path(SettingsController::AVATAR_DIR));
        File::put(public_path($path), $body);
        $sources['avatar'] = OidcClaims::TSOY_ID;
        $user->forceFill(['avatar' => $path, 'claim_sources' => $sources])->save();
    }

    private static function fromIssuer(string $url): bool
    {
        $issuer = parse_url(SsoConfig::issuer());
        $u = parse_url($url);

        return is_array($u) && is_array($issuer) && isset($u['host'], $issuer['host'])
            && strcasecmp($u['host'], $issuer['host']) === 0
            && in_array(strtolower($u['scheme'] ?? ''), ['https', 'http'], true);
    }

    /** Прежняя копия от SSO — с диска; фото человека не трогаем. */
    private static function drop(User $user): void
    {
        if (is_string($user->avatar) && str_starts_with($user->avatar, SettingsController::AVATAR_DIR.'/'.$user->id.'-sso-')) {
            File::delete(public_path($user->avatar));
        }
    }
}
