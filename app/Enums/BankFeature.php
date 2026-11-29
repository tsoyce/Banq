<?php

namespace App\Enums;

/** A200 · Что можно сделать в финансовой организации (banks.features). */
enum BankFeature: string
{
    case Accounts = 'accounts';
    case Cards = 'cards';
    case Salary = 'salary';
    case Deposits = 'deposits';
    case Loans = 'loans';
    case Mortgage = 'mortgage';
    case Transfers = 'transfers';
    case Business = 'business';

    public function label(): string
    {
        return match ($this) {
            self::Accounts => 'Текущие счета',
            self::Cards => 'Карты',
            self::Salary => 'Зарплатный проект',
            self::Deposits => 'Вклады',
            self::Loans => 'Кредиты',
            self::Mortgage => 'Ипотека',
            self::Transfers => 'Переводы и платежи',
            self::Business => 'Для бизнеса',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Accounts => 'wallet',
            self::Cards => 'card',
            self::Salary => 'cash',
            self::Deposits => 'piggy',
            self::Loans => 'coins',
            self::Mortgage => 'home',
            self::Transfers => 'send',
            self::Business => 'box',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $f) => [$f->value => $f->label()])->all();
    }

    /** @return list<self> */
    public static function list(?array $values): array
    {
        return array_values(array_filter(array_map(fn ($v) => self::tryFrom((string) $v), (array) $values)));
    }

    public static function fromLabel(?string $text): ?self
    {
        $t = mb_strtolower(trim((string) $text));
        if ($k = self::tryFrom($t)) {
            return $k;
        }
        foreach (self::cases() as $f) {
            if ($t !== '' && str_starts_with(mb_strtolower($f->label()), $t)) {
                return $f;
            }
        }

        return match (true) {
            str_contains($t, 'счет') || str_contains($t, 'счёт') => self::Accounts,
            str_contains($t, 'карт') => self::Cards,
            str_contains($t, 'зарплат') || str_contains($t, 'зп') => self::Salary,
            str_contains($t, 'вклад') || str_contains($t, 'депозит') => self::Deposits,
            str_contains($t, 'ипотек') => self::Mortgage,
            str_contains($t, 'кредит') => self::Loans,
            str_contains($t, 'перевод') || str_contains($t, 'платеж') || str_contains($t, 'платёж') => self::Transfers,
            str_contains($t, 'бизнес') || str_contains($t, 'юр') => self::Business,
            default => null,
        };
    }
}
