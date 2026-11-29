<?php

namespace App\Enums;

/**
 * A80 · Вид кредита. У каждого вида — аудитория по умолчанию (физлица / бизнес), но аудитория хранится
 * отдельно (loans.audience): ипотека бывает и для ИП, овердрафт — и для физлиц.
 */
enum LoanKind: string
{
    case Consumer = 'consumer';
    case Mortgage = 'mortgage';
    case Auto = 'auto';
    case Refinance = 'refinance';
    case Secured = 'secured';
    case WorkingCapital = 'working_capital';
    case Investment = 'investment';
    case Overdraft = 'overdraft';

    public function label(): string
    {
        return match ($this) {
            self::Consumer => 'Потребительский',
            self::Mortgage => 'Ипотека',
            self::Auto => 'Автокредит',
            self::Refinance => 'Рефинансирование',
            self::Secured => 'Под залог',
            self::WorkingCapital => 'На оборотные средства',
            self::Investment => 'Инвестиционный',
            self::Overdraft => 'Овердрафт',
        };
    }

    /** «Потребительские кредиты» — для заголовков и вкладок. */
    public function plural(): string
    {
        return match ($this) {
            self::Consumer => 'Потребительские',
            self::Mortgage => 'Ипотека',
            self::Auto => 'Автокредиты',
            self::Refinance => 'Рефинансирование',
            self::Secured => 'Под залог',
            self::WorkingCapital => 'Оборотные',
            self::Investment => 'Инвестиционные',
            self::Overdraft => 'Овердрафты',
        };
    }

    /** «среди потребительских кредитов» — со строчной. */
    public function genitivePlural(): string
    {
        return match ($this) {
            self::Consumer => 'потребительских кредитов',
            self::Mortgage => 'ипотечных программ',
            self::Auto => 'автокредитов',
            self::Refinance => 'программ рефинансирования',
            self::Secured => 'кредитов под залог',
            self::WorkingCapital => 'оборотных кредитов',
            self::Investment => 'инвестиционных кредитов',
            self::Overdraft => 'овердрафтов',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Consumer => 'Наличными или на карту, на любые цели',
            self::Mortgage => 'Жильё в кредит: новостройка, вторичка, госпрограммы',
            self::Auto => 'Новые и подержанные машины, залог — авто',
            self::Refinance => 'Перекредитовать долги других банков дешевле',
            self::Secured => 'Крупная сумма под залог недвижимости или депозита',
            self::WorkingCapital => 'Пополнить оборот: товар, зарплаты, сезонность',
            self::Investment => 'Оборудование, транспорт, недвижимость для дела',
            self::Overdraft => 'Кредитный лимит на счёте — на кассовые разрывы',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Consumer => 'wallet',
            self::Mortgage => 'home',
            self::Auto => 'car',
            self::Refinance => 'swap',
            self::Secured => 'key',
            self::WorkingCapital => 'coins',
            self::Investment => 'chart',
            self::Overdraft => 'layers',
        };
    }

    /** Для кого вид чаще всего — подсказка при создании и в импорте, если аудитория не указана. */
    public function audience(): CardAudience
    {
        return match ($this) {
            self::WorkingCapital, self::Investment, self::Overdraft => CardAudience::Business,
            default => CardAudience::Personal,
        };
    }

    /** Множитель суммы по умолчанию в калькуляторе каталога (ипотека — крупнее потребительского). */
    public function amountFactor(): float
    {
        return match ($this) {
            self::Mortgage => 12.5,
            self::Auto => 4.0,
            self::Secured, self::Investment => 5.0,
            self::WorkingCapital => 5.0,
            self::Refinance => 1.5,
            default => 1.0,
        };
    }

    /** Срок по умолчанию в калькуляторе каталога, мес. */
    public function defaultTerm(): int
    {
        return match ($this) {
            self::Mortgage => 180,
            self::Auto, self::Secured, self::Investment => 60,
            self::Overdraft => 12,
            self::WorkingCapital => 24,
            default => 36,
        };
    }

    /** @return list<self> виды, которые обычно у аудитории (порядок вкладок) */
    public static function for(?CardAudience $audience): array
    {
        return array_values(array_filter(self::cases(), fn (self $k) => ! $audience || $k->audience() === $audience
            || ($audience === CardAudience::Business && in_array($k, [self::Mortgage, self::Auto, self::Secured, self::Refinance], true))));
    }

    /** Понимает подписи из таблиц: «потреб», «ипотека», «авто», «рефинанс», «залог», «оборот», «инвест», «овердрафт». */
    public static function fromLabel(?string $s): ?self
    {
        $s = mb_strtolower(trim((string) $s));
        if ($s === '') {
            return null;
        }

        return self::tryFrom($s) ?? match (true) {
            (bool) preg_match('/^(потреб|налич|беззалог|на любые|consumer|personal|cash)/u', $s) => self::Consumer,
            (bool) preg_match('/(ипотек|жиль|mortgage|housing)/u', $s) => self::Mortgage,
            (bool) preg_match('/^(авто|машин|car|auto)/u', $s) => self::Auto,
            (bool) preg_match('/^(рефин|перекред|refin)/u', $s) => self::Refinance,
            (bool) preg_match('/(залог|secured|collateral)/u', $s) => self::Secured,
            (bool) preg_match('/(оборот|working)/u', $s) => self::WorkingCapital,
            (bool) preg_match('/(инвест|invest)/u', $s) => self::Investment,
            (bool) preg_match('/^(овердр|overdraft)/u', $s) => self::Overdraft,
            default => null,
        };
    }
}
