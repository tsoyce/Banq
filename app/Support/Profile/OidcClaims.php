<?php

namespace App\Support\Profile;

use App\Models\User;
use App\Models\UserIdentity;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * A211 · Профиль ⇄ стандартные claims OpenID Connect (OIDC Core 1.0, §5.1).
 * Заготовка для входа через TSOY ID (id.tsoy.my): сам вход пока не подключён,
 * но ответ userinfo / id_token уже можно разложить по профилю одним вызовом apply().
 *
 * Правило слияния: поле от провайдера записывается, если в профиле пусто или поле и раньше пришло от него;
 * то, что человек заполнил сам, не перетирается. Пришедшие поля отмечаются в users.claim_sources —
 * в кабинете они только для чтения («меняется в TSOY ID»).
 */
final class OidcClaims
{
    public const TSOY_ID = 'tsoy-id';

    /** Провайдеры входа: код → подпись и адрес кабинета, где правятся данные. */
    public const PROVIDERS = [
        self::TSOY_ID => ['label' => 'TSOY ID', 'url' => 'https://id.tsoy.my'],
    ];

    /** claim → колонка users. Адрес (address.locality / address.country) — отдельно. */
    public const MAP = [
        'name' => 'name',
        'given_name' => 'given_name',
        'family_name' => 'family_name',
        'middle_name' => 'middle_name',
        'birthdate' => 'birthdate',
        'gender' => 'gender',
        'phone_number' => 'phone_number',
        'website' => 'website',
        'locale' => 'locale',
        'zoneinfo' => 'zoneinfo',
    ];

    /** Профиль → claims (для API, выгрузки и будущей синхронизации в обратную сторону). Пустые claims не включаются. */
    public static function toClaims(User $user): array
    {
        $claims = [
            'name' => $user->name,
            'preferred_username' => $user->username,
            'given_name' => $user->given_name,
            'family_name' => $user->family_name,
            'middle_name' => $user->middle_name,
            'nickname' => $user->name,
            'picture' => $user->avatarUrl(),
            'website' => $user->website,
            'email' => $user->email,
            'email_verified' => $user->email_verified_at !== null,
            'gender' => $user->gender,
            'birthdate' => $user->birthdate?->format('Y-m-d'),
            'zoneinfo' => $user->zoneinfo,
            'locale' => $user->locale,
            'phone_number' => $user->phone_number,
            'phone_number_verified' => $user->phone_number ? $user->phone_verified_at !== null : null,
            'address' => array_filter(['locality' => $user->city, 'country' => $user->country_code]) ?: null,
            'updated_at' => $user->updated_at?->getTimestamp(),
        ];

        return array_filter($claims, fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Разложить claims провайдера по профилю и запомнить связку provider+sub.
     * $login = false — данные пришли событием (A381), а не входом.
     *
     * @return list<string> поля профиля, которые изменились
     */
    public static function apply(User $user, array $claims, string $provider = self::TSOY_ID, bool $login = true): array
    {
        $sources = $user->claim_sources ?? [];
        $changed = [];
        $put = function (string $column, mixed $value) use ($user, $provider, &$sources, &$changed) {
            if ($value === null || $value === '') {
                return;
            }
            $own = ($sources[$column] ?? null) === $provider;
            if (! $own && filled($user->getAttribute($column))) {
                return; // заполнено человеком — не трогаем
            }
            if ((string) self::raw($user, $column) !== (string) $value) {
                $user->setAttribute($column, $value);
                $changed[] = $column;
            }
            $sources[$column] = $provider;
        };

        foreach (self::MAP as $claim => $column) {
            $put($column, self::clean($claim, $claims[$claim] ?? null));
        }
        $address = is_array($claims['address'] ?? null) ? $claims['address'] : [];
        $put('city', self::clean('locality', $address['locality'] ?? null));
        $put('country_code', self::clean('country', $address['country'] ?? null));

        if (array_key_exists('phone_number_verified', $claims) && ($sources['phone_number'] ?? null) === $provider) {
            $user->phone_verified_at = $claims['phone_number_verified'] ? ($user->phone_verified_at ?? now()) : null;
        }
        if (($claims['email_verified'] ?? false) && isset($claims['email']) && strcasecmp((string) $claims['email'], (string) $user->email) === 0) {
            $user->email_verified_at ??= now();
        }

        DB::transaction(function () use ($user, $provider, $claims, $sources, $login) {
            $user->claim_sources = $sources;
            $user->claims_synced_at = now();
            $user->save();

            if (isset($claims['sub']) && (string) $claims['sub'] !== '') {
                // A381: событие user.updated — не вход, время входа не трогаем
                UserIdentity::updateOrCreate(
                    ['provider' => $provider, 'subject' => (string) $claims['sub']],
                    ['user_id' => $user->id, 'email' => $claims['email'] ?? null, 'claims' => $claims]
                        + ($login ? ['last_login_at' => now()] : []),
                );
            }
        });

        return $changed;
    }

    /** Провайдер, от которого пришло поле профиля (null — заполнено человеком). */
    public static function source(User $user, string $column): ?string
    {
        return ($user->claim_sources ?? [])[$column] ?? null;
    }

    /** Приведение значения claim к виду колонки; неверное значение — null (поле не трогаем). */
    private static function clean(string $claim, mixed $value): mixed
    {
        if (! is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return match ($claim) {
            // OIDC допускает «0000-MM-DD» (год скрыт) и «YYYY» — такие даты не сохраняем
            'birthdate' => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && $m[1] !== '0000' && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null,
            'gender' => mb_substr(mb_strtolower($value), 0, 16) ?: null,
            'phone_number' => ProfileFields::normalizePhone($value),
            'website' => preg_match('~^https?://~i', $value) ? mb_substr($value, 0, 191) : null,
            'country' => preg_match('/^[A-Za-z]{2}$/', $value) ? strtoupper($value) : null,
            'locale' => preg_match('/^[a-z]{2,3}([-_][A-Za-z]{2,4})?$/', $value) ? str_replace('_', '-', $value) : null,
            'zoneinfo' => in_array($value, timezone_identifiers_list(), true) ? $value : null,
            'name', 'given_name', 'family_name', 'middle_name' => mb_substr($value, 0, 60) ?: null,
            'locality' => mb_substr($value, 0, 80) ?: null,
            default => $value ?: null,
        };
    }

    private static function raw(User $user, string $column): mixed
    {
        $v = $user->getAttribute($column);

        return $v instanceof CarbonInterface ? $v->format('Y-m-d') : $v;
    }
}
