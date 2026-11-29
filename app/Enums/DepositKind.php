<?php

namespace App\Enums;

/**
 * A200 · Вид вклада — программа, а не режим операций (режим — DepositType: несрочный / срочный / сберегательный).
 * Особые виды (с господдержкой, жилстройсбережения, ПДС) не смешиваются с обычными вкладами в подборках и рейтингах ставок:
 * их доход складывается не только из ставки банка.
 */
enum DepositKind: string
{
    case Standard = 'standard';
    case Education = 'education';
    case Housing = 'housing';
    case LongTerm = 'long_term';
    case Islamic = 'islamic';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Standard => 'Обычный вклад',
            self::Education => 'Образовательный',
            self::Housing => 'Жилстройсбережения',
            self::LongTerm => 'Долгосрочные сбережения',
            self::Islamic => 'Исламский (инвестиционный)',
            self::Other => 'Другая программа',
        };
    }

    /** Подпись вкладки каталога. */
    public function tab(): string
    {
        return match ($this) {
            self::Standard => 'Обычные',
            self::Education => 'Образовательные',
            self::Housing => 'Жилищные',
            self::LongTerm => 'ПДС',
            self::Islamic => 'Исламские',
            self::Other => 'Другие',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Standard => 'Доход — только ставка банка',
            self::Education => 'Накопления на учёбу ребёнка, государство доплачивает премию (в Казахстане — вклад «Келешек» и др.)',
            self::Housing => 'Накопления на жильё с премией государства и правом на льготный жилищный заём (Отбасы банк)',
            self::LongTerm => 'Программа долгосрочных сбережений (Россия): взносы через НПФ, софинансирование государства, ближе к пенсионным накоплениям',
            self::Islamic => 'Доход — доля прибыли банка, а не фиксированная ставка (мудараба)',
            self::Other => 'Особые условия — смотрите описание',
        };
    }

    /** Типично есть доплата государства. */
    public function stateSupported(): bool
    {
        return in_array($this, [self::Education, self::Housing, self::LongTerm], true);
    }

    public function isSpecial(): bool
    {
        return $this !== self::Standard;
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $k) => [$k->value => $k->label()])->all();
    }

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
            str_contains($t, 'обыч') || str_contains($t, 'стандарт') => self::Standard,
            str_contains($t, 'образ') || str_contains($t, 'educat') || str_contains($t, 'келешек') => self::Education,
            str_contains($t, 'жил') || str_contains($t, 'housing') => self::Housing,
            str_contains($t, 'пдс') || str_contains($t, 'долгосроч') || str_contains($t, 'long') => self::LongTerm,
            str_contains($t, 'ислам') || str_contains($t, 'мудараб') || str_contains($t, 'islam') => self::Islamic,
            default => null,
        };
    }
}
