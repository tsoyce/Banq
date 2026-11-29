<?php

namespace App\Enums;

/**
 * A200 · Тип финансовой организации. Не все «банки» — обычные банки: Отбасы банк — государственный оператор
 * жилстройсбережений и ипотеки (без карт и зарплаты), ДОМ.РФ — институт развития, но со счетами и картами.
 * Что именно умеет организация — отдельно, в BankFeature (banks.features).
 */
enum BankKind: string
{
    case Universal = 'universal';
    case Housing = 'housing';
    case Development = 'development';
    case Islamic = 'islamic';
    case Digital = 'digital';
    case Specialized = 'specialized';

    public function label(): string
    {
        return match ($this) {
            self::Universal => 'Универсальный банк',
            self::Housing => 'Жилищный / ипотечный',
            self::Development => 'Институт развития',
            self::Islamic => 'Исламский банк',
            self::Digital => 'Цифровой банк',
            self::Specialized => 'Специализированная организация',
        };
    }

    /** Коротко — для меток на карточках и фильтров. */
    public function short(): string
    {
        return match ($this) {
            self::Universal => 'универсальные',
            self::Housing => 'жилищные',
            self::Development => 'развития',
            self::Islamic => 'исламские',
            self::Digital => 'цифровые',
            self::Specialized => 'специализированные',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Universal => 'Счета, карты, вклады и кредиты для всех',
            self::Housing => 'Жилстройсбережения и ипотека, часто — государственная программа (Отбасы банк)',
            self::Development => 'Государственный институт: проекты, ипотека, госпрограммы (ДОМ.РФ, БРК, ВЭБ.РФ)',
            self::Islamic => 'Работает по принципам исламского финансирования: без процентов, на партнёрстве',
            self::Digital => 'Без отделений, всё — в приложении',
            self::Specialized => 'Узкий профиль: только отдельные продукты',
        };
    }

    /** Типичные возможности — подставляются в форму при выборе типа из справочника. */
    public function typicalFeatures(): array
    {
        return array_map(fn (BankFeature $f) => $f->value, match ($this) {
            self::Housing => [BankFeature::Deposits, BankFeature::Mortgage, BankFeature::Loans],
            self::Development => [BankFeature::Loans, BankFeature::Mortgage, BankFeature::Business],
            self::Specialized => [BankFeature::Deposits, BankFeature::Loans],
            default => BankFeature::cases(),
        });
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $k) => [$k->value => $k->label()])->all();
    }

    /** Подписи для импорта: «ипотечный», «жилстройсберегательный», «исламский»… */
    public static function fromLabel(?string $text): ?self
    {
        $t = mb_strtolower(trim((string) $text));
        if ($t === '') {
            return null;
        }
        if ($k = self::tryFrom($t)) {
            return $k;
        }

        return match (true) {
            str_contains($t, 'универс') || $t === 'банк' => self::Universal,
            str_contains($t, 'жил') || str_contains($t, 'ипотеч') || str_contains($t, 'mortgage') => self::Housing,
            str_contains($t, 'развит') || str_contains($t, 'develop') => self::Development,
            str_contains($t, 'ислам') || str_contains($t, 'islam') => self::Islamic,
            str_contains($t, 'цифр') || str_contains($t, 'онлайн') || str_contains($t, 'neo') => self::Digital,
            str_contains($t, 'специал') || str_contains($t, 'special') => self::Specialized,
            default => null,
        };
    }
}
