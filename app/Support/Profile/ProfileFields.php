<?php

namespace App\Support\Profile;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * A210 · Личные данные профиля и кто их видит.
 *
 * Уровни видимости: public — все, members — вошедшие на сайт, private — только владелец (и он сам в кабинете).
 * У даты рождения свои варианты: только возраст, день и месяц (без года), полностью.
 * Почта не показывается никогда; «о себе», имя на сайте и фото — всегда (это и есть карточка).
 */
final class ProfileFields
{
    public const PUBLIC = 'public';

    public const MEMBERS = 'members';

    public const PRIVATE = 'private';

    /** Общие уровни: значение → подпись в кабинете. */
    public const LEVELS = [
        self::PUBLIC => 'Всем',
        self::MEMBERS => 'Вошедшим',
        self::PRIVATE => 'Только мне',
    ];

    /** Дата рождения: что показать в карточке. */
    public const BIRTHDATE_LEVELS = [
        'age' => 'Только возраст',
        'birthday' => 'День и месяц',
        'full' => 'Дату полностью',
        self::PRIVATE => 'Только мне',
    ];

    /** Пол: значение claim `gender` → подпись. Другие строки провайдера сохраняются как есть. */
    public const GENDERS = ['female' => 'Женский', 'male' => 'Мужской'];

    /** Поле видимости → [подпись, значение по умолчанию]. По умолчанию открыто только то, что было видно до A208. */
    public const PRIVACY = [
        'full_name' => ['Фамилия и отчество', self::PRIVATE],
        'birthdate' => ['Дата рождения', self::PRIVATE],
        'gender' => ['Пол', self::PRIVATE],
        'location' => ['Город и страна', self::PUBLIC],
        'phone' => ['Телефон', self::PRIVATE],
        'website' => ['Сайт', self::PUBLIC],
    ];

    /** Варианты видимости поля. */
    public static function levels(string $key): array
    {
        return $key === 'birthdate' ? self::BIRTHDATE_LEVELS : self::LEVELS;
    }

    /** Видимость поля у пользователя с учётом значения по умолчанию и допустимых вариантов. */
    public static function visibility(User $user, string $key): string
    {
        $value = ($user->privacy ?? [])[$key] ?? self::PRIVACY[$key][1] ?? self::PRIVATE;

        return array_key_exists($value, self::levels($key)) ? $value : self::PRIVACY[$key][1];
    }

    /** Видно ли поле этому зрителю. Владелец видит всё только в кабинете — на карточке он видит то же, что вошедший. */
    public static function visibleTo(User $user, string $key, ?User $viewer): bool
    {
        $level = self::visibility($user, $key);

        return match ($level) {
            self::PRIVATE => false,
            self::MEMBERS => $viewer !== null,
            default => true, // public и варианты даты рождения
        };
    }

    /**
     * Строки для публичной карточки: [иконка, подпись, значение, ссылка?] — только то, что разрешено показать зрителю.
     *
     * @return list<array{icon: string, label: string, value: string, href: ?string}>
     */
    public static function facts(User $user, ?User $viewer): array
    {
        $facts = [];
        $add = function (string $key, string $icon, string $label, ?string $value, ?string $href = null) use (&$facts, $user, $viewer) {
            if ($value !== null && $value !== '' && self::visibleTo($user, $key, $viewer)) {
                $facts[] = compact('icon', 'label', 'value', 'href');
            }
        };

        $add('location', 'pin', 'Где', $user->location(true));
        $add('birthdate', 'calendar', self::visibility($user, 'birthdate') === 'age' ? 'Возраст' : 'День рождения', self::birthdateText($user));
        $add('gender', 'user', 'Пол', self::genderLabel($user->gender));
        $add('phone', 'phone', 'Телефон', $user->phone_number ? self::formatPhone($user->phone_number) : null, $user->phone_number ? 'tel:'.$user->phone_number : null);
        $add('website', 'globe', 'Сайт', $user->website ? self::host($user->website) : null, $user->website);

        return $facts;
    }

    /** «Ким Анна Сергеевна» → на карточке «Анна Сергеевна Ким», если разрешено. */
    public static function fullName(User $user, ?User $viewer): ?string
    {
        if (! self::visibleTo($user, 'full_name', $viewer)) {
            return null;
        }
        $full = collect([$user->given_name ?: null, $user->middle_name, $user->family_name])->filter()->join(' ');

        return $full !== '' && $user->family_name && mb_strtolower($full) !== mb_strtolower(trim($user->name)) ? $full : null;
    }

    public static function genderLabel(?string $gender): ?string
    {
        return $gender ? (self::GENDERS[$gender] ?? $gender) : null;
    }

    public static function age(?CarbonInterface $birthdate): ?int
    {
        return $birthdate ? (int) $birthdate->diffInYears(now()->startOfDay(), true) : null;
    }

    /** Дата рождения в том виде, который выбрал владелец. */
    public static function birthdateText(User $user): ?string
    {
        $d = $user->birthdate;
        if (! $d) {
            return null;
        }
        $age = self::age($d);

        return match (self::visibility($user, 'birthdate')) {
            'age' => $age.' '.plural($age, 'год', 'года', 'лет'),
            'birthday' => $d->locale('ru')->isoFormat('D MMMM'),
            'full' => $d->locale('ru')->isoFormat('D MMMM YYYY'),
            default => null,
        };
    }

    /**
     * Номер к виду E.164: «+7 (701) 123-45-67» → «+77011234567». Без «+» — null (код страны угадывать не берёмся:
     * «8 701…» в Казахстане и «8 10…» в России значат разное).
     */
    public static function normalizePhone(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $raw);

        return str_starts_with($raw, '+') && preg_match('/^[1-9]\d{6,14}$/', $digits) ? '+'.$digits : null;
    }

    /** +77011234567 → «+7 701 123 45 67»; для других длин — группы по 3. Код страны берётся из справочника стран. */
    public static function formatPhone(string $e164): string
    {
        $digits = ltrim($e164, '+');
        $code = collect(\App\Support\Reference\CountryCatalog::all())->pluck('phone_code')->unique()
            ->map(fn ($c) => ltrim((string) $c, '+'))->filter(fn ($c) => $c !== '' && str_starts_with($digits, $c))
            ->sortByDesc(fn ($c) => strlen($c))->first() ?? substr($digits, 0, 1);
        $rest = substr($digits, strlen($code));
        $groups = strlen($rest) === 10 ? [substr($rest, 0, 3), substr($rest, 3, 3), substr($rest, 6, 2), substr($rest, 8)] : str_split($rest, 3);

        return '+'.$code.' '.implode(' ', $groups);
    }

    public static function host(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST) ?: $url;
        $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/');

        return preg_replace('/^www\./', '', $host).$path;
    }
}
