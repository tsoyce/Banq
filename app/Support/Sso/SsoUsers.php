<?php

namespace App\Support\Sso;

use App\Models\User;
use App\Models\UserIdentity;
use App\Support\Profile\OidcClaims;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A283 · Человек из SSO → учётная запись сайта (integration.md §3, шаг 4). Первое совпадение выигрывает:
 *
 *   0. Привязка из кабинета: вошедший сам нажал «Привязать TSOY ID» — sub достаётся ему.
 *   1. По sub — он вечен.
 *   2. По подтверждённой почте: email_verified, ровно одна запись с этим адресом, к ней ещё не привязан TSOY ID.
 *   3. Владелец установки (тот, кто открыл ссылку установки) — по его почте, даже если в SSO она не подтверждена:
 *      это имя, названное самим SSO, а не догадка по совпадению.
 *   4. Не нашли — заводим.
 *
 * По логину не сопоставляем: у сайта адрес профиля генерируется сам, и «ivanov» здесь и там — разные люди.
 */
final class SsoUsers
{
    /** Ступени ролей сайта: выше — больше прав. */
    private const RANK = ['user' => 0, 'tester' => 1, 'moderator' => 2, 'editor' => 3, 'admin' => 4];

    public static function resolve(array $claims, ?User $linking = null): User
    {
        $sub = (string) $claims['sub'];
        $bound = UserIdentity::where('provider', OidcClaims::TSOY_ID)->where('subject', $sub)->first()?->user;

        if ($linking) {
            if ($bound && ! $bound->is($linking)) {
                throw new RuntimeException('Этот аккаунт TSOY ID уже привязан к другому пользователю сайта.');
            }
            $other = $linking->identities()->where('provider', OidcClaims::TSOY_ID)->where('subject', '!=', $sub)->exists();
            if ($other) {
                throw new RuntimeException('К вашему аккаунту уже привязан другой TSOY ID.');
            }

            return $linking;
        }
        if ($bound) {
            return $bound;
        }

        $email = isset($claims['email']) ? Str::lower(trim((string) $claims['email'])) : '';
        if ($email !== '' && ($claims['email_verified'] ?? false) === true && ($user = self::unlinkedByEmail($email))) {
            return self::claimByEmail($user);
        }

        $owner = SsoConfig::owner();
        if (($owner['sub'] ?? '') !== '' && hash_equals((string) $owner['sub'], $sub)
            && ($ownerEmail = Str::lower((string) ($owner['email'] ?? ''))) !== '' && ($user = self::unlinkedByEmail($ownerEmail))) {
            return $user;
        }

        // Неподтверждённая или занятая почта новой записи не достаётся: иначе заявленный чужой адрес
        // открыл бы дорогу к сбросу пароля той учётной записи.
        $free = $email !== '' && ! User::whereRaw('lower(email) = ?', [$email])->exists();

        $user = User::create([
            'name' => self::displayName($claims),
            'email' => $free ? $email : null,
            'password' => Str::random(40), // входит только через SSO: пароля, который он знал бы, нет
            'role' => 'user',
        ]);
        if ($free && ($claims['email_verified'] ?? false) === true) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user;
    }

    /** Профиль из claims, привязка sub, роль; включает обратно отключённого событиями SSO — раз SSO пустил, доступ есть. */
    public static function sync(User $user, array $claims): void
    {
        OidcClaims::apply($user, $claims);
        $user->refresh();
        SsoAvatar::sync($user, $claims); // A380 · аватар — копией, только если сменился

        $changed = false;
        if ($user->disabled_at && in_array($user->disabled_reason, SsoEvents::DISABLING, true)) {
            $user->forceFill(['disabled_at' => null, 'disabled_reason' => null]);
            $changed = true;
        }

        $changed = self::roleFrom($user, $claims) || $changed;
        if ($changed) {
            $user->save();
        }
    }

    /**
     * A381 · Событие user.updated (TSID 5.15): человек поменял профиль в TSOY ID — копия на сайте обновляется
     * сразу, без перезахода. Claims в событии — те же, что при входе, по scope портала; старый TSID шлёт
     * только список полей — тогда свежие данные приедут со следующим входом.
     */
    public static function applyProfile(User $user, array $data): void
    {
        $claims = is_array($data['claims'] ?? null) ? $data['claims'] : null;
        if ($claims === null) {
            return;
        }
        OidcClaims::apply($user, $claims, OidcClaims::TSOY_ID, false);
        $user->refresh();
        if (array_key_exists('picture', $claims) || in_array('picture', (array) ($data['fields'] ?? []), true)) {
            SsoAvatar::sync($user, $claims);
        }
    }

    /**
     * A350 · Событие access.changed (TSID 5.12): роль на сайте — по тем же roles и access_level, что при входе.
     * Понижение снимает права сразу: middleware берёт роль из базы на каждом запросе.
     */
    public static function applyRole(User $user, array $claims): void
    {
        if (self::roleFrom($user, $claims)) {
            $user->save();
        }
    }

    /** Роль по claims в модель (без сохранения); true — роль сменилась. */
    private static function roleFrom(User $user, array $claims): bool
    {
        $target = self::roleFromClaims($claims);
        if ($target === null || $target === $user->role) {
            return false;
        }
        $sources = $user->claim_sources ?? [];
        $up = (self::RANK[$target] ?? 0) > (self::RANK[$user->role] ?? 0);
        // Повышать — всегда; понижать — только роль, которую раньше выдал сам SSO.
        // Роль, выданную на сайте руками, SSO не отнимает: так владелец не запрёт себя
        // в собственной админке, пока в SSO не заведены роли портала (integration.md §4.1, «ловушка»).
        if (! $up && ($sources['role'] ?? null) !== OidcClaims::TSOY_ID) {
            return false;
        }
        $user->role = $target;
        $sources['role'] = OidcClaims::TSOY_ID;
        $user->claim_sources = $sources;

        return true;
    }

    /**
     * Роль сайта по токену. Роли портала заведены — в roles наши слаги (admin, editor, moderator, tester, user); не заведены —
     * судим по access_level: 70+ администратор, 60+ редактор, 55+ модератор. Тестера (A621) по числу не угадать:
     * на той же ступени 50 стоят аудитор и поддержка, поэтому он — только по слову. null — scope roles не выдан, права не трогаем.
     */
    public static function roleFromClaims(array $claims): ?string
    {
        if (! array_key_exists('roles', $claims) && ! array_key_exists('access_level', $claims)) {
            return null;
        }
        $roles = array_map('strval', (array) ($claims['roles'] ?? []));
        $level = (int) ($claims['access_level'] ?? 0);

        return match (true) {
            in_array('admin', $roles, true) || $level >= 70 => 'admin',
            in_array('editor', $roles, true) || $level >= 60 => 'editor',
            in_array('moderator', $roles, true) || $level >= 55 => 'moderator',
            in_array('tester', $roles, true) => 'tester',
            default => 'user',
        };
    }

    /**
     * A586 · Почту на сайте не подтверждали, а в TSOY ID подтвердили: дальше вход — через TSOY ID, пароль сайта
     * заменяется случайным, прежние сессии и «запомнить меня» закрываются (AuthenticateSession, A587).
     * Новый пароль задают в настройках через TSOY ID (A583).
     * Роль, выданную на сайте руками, владелец дал уже знакомому человеку — у сотрудника пароль остаётся
     * (аварийный вход /login/staff, A392).
     */
    private static function claimByEmail(User $user): User
    {
        if ($user->email_verified_at === null && ! $user->isStaff()) {
            $user->forceFill(['password' => Str::random(40), 'remember_token' => Str::random(60)])->save();
        }

        return $user;
    }

    private static function unlinkedByEmail(string $email): ?User
    {
        $found = User::whereRaw('lower(email) = ?', [$email])->limit(2)->get();
        if ($found->count() !== 1) {
            return null;
        }
        $user = $found->first();

        return $user->identities()->where('provider', OidcClaims::TSOY_ID)->exists() ? null : $user;
    }

    private static function displayName(array $claims): string
    {
        foreach (['name', 'preferred_username', 'given_name'] as $k) {
            if (($v = trim((string) ($claims[$k] ?? ''))) !== '') {
                return mb_substr($v, 0, 60);
            }
        }

        return 'Читатель';
    }
}
