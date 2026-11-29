<?php

namespace App\Support\Reference;

/**
 * A220 · Линейки уровней карт всех платёжных систем — единый источник для сидера (A30), автозаполнения в админке (A181)
 * и синхронизации справочника на уже установленном сайте (миграция 2026_11_29_020000).
 *
 * Порядок в списке = место в линейке (level): у физлиц и у бизнеса своя лестница, ранг считается внутри неё и не ограничен
 * шестью ступенями. Привилегия «Название: подробность» в матрице на странице системы встаёт строкой «Название» со значением
 * «подробность» в колонке уровня. Visa и Mastercard — по официальным сайтам (visa.com.kz, mastercard.com/kz), ноябрь 2026;
 * у остальных систем — типичный набор по сегменту. Без запятых в строках привилегий: в CSV-обмене список делится по запятой. Точные условия карты задаёт банк-эмитент.
 */
final class CardTierLadders
{
    // Словарь привилегий: одинаковые строки у разных уровней складываются в одну строку матрицы.
    public const CONTACTLESS = 'Бесконтактная оплата и мобильные кошельки';

    public const SECURE = 'Оплата в интернете с 3-D Secure';

    public const ONLINE_AUTH = 'Онлайн-авторизация каждой операции';

    public const INSTANT = 'Неименная карта сразу в отделении';

    public const ZERO = 'Гарантия нулевой ответственности';

    public const SUPPORT = 'Круглосуточная поддержка по всему миру';

    public const EMERGENCY = 'Экстренная замена карты и выдача наличных за рубежом';

    public const PARTNERS = 'Скидки и предложения партнёров';

    public const MORE_PARTNERS = 'Расширенные предложения партнёров';

    public const REWARDS = 'Кэшбэк или бонусы за покупки';

    public const INSURANCE = 'Страхование путешествий';

    public const HOTELS = 'Скидки на отели и аренду авто';

    public const ASSISTANT = 'Цифровой консьерж 24/7';

    public const LOUNGES = 'Бизнес-залы аэропортов';

    public const FAST_TRACK = 'Fast Track в аэропортах';

    public const PRIORITY = 'Приоритетные сервисы в поездках';

    public const CONCIERGE = 'Персональный консьерж 24/7';

    public const LIMITS = 'Высокие лимиты операций';

    public const VIP = 'VIP-доступ к событиям и бронированиям';

    public const GADGETS = 'Страхование гаджетов и аренды авто';

    public const ROAMING = 'Интернет в роуминге';

    public const INVITE = 'Только по приглашению';

    public const REPORTS = 'Отчёты по операциям и контроль расходов';

    public const STAFF = 'Лимиты по картам сотрудников';

    public const TRIPS = 'Помощь в командировках';

    public const CLWI = 'Страховка от нецелевого использования карт';

    public const LUXURY = 'Отели Visa Luxury Hotel Collection';

    private const VISA_KZ = 'https://www.visa.com.kz/ru_KZ/pay-with-visa/';

    private const VISA_IMG = 'https://www.visa.com.kz/dam/VCOM/regional/cemea/generic-cemea/pay-with-visa/find-a-card/cards/';

    private const MC_KZ = 'https://www.mastercard.com/kz/ru/personal/find-a-card/';

    private const MC_IMG = 'https://www.mastercard.com/adobe/dynamicmedia/deliver/';

    /**
     * Линейка системы по коду: [['code', 'name', 'segment', 'level', 'privileges', 'description'?, 'badge'?, 'source'?], …]
     * — физлица по возрастанию, затем бизнес по возрастанию.
     */
    public static function for(string $system): array
    {
        $rows = self::ladders()[$system] ?? [];
        $out = [];
        $rank = ['personal' => 0, 'business' => 0];
        foreach ($rows as $r) {
            [$code, $name, $segment] = $r;
            $extra = $r[4] ?? [];
            $group = $segment === 'business' ? 'business' : 'personal';
            $out[] = ['code' => $code, 'name' => $name, 'segment' => $segment, 'level' => ++$rank[$group],
                'privileges' => $r[3] ?? self::generic($segment, $rank[$group])] + $extra;
        }

        return $out;
    }

    /** Коды систем, для которых есть линейка. */
    public static function systems(): array
    {
        return array_keys(self::ladders());
    }

    /** Типичный набор по сегменту — для систем без официальной разбивки. */
    public static function generic(string $segment, int $rank = 1): array
    {
        $base = [self::CONTACTLESS, self::SECURE];
        $gold = [...$base, self::SUPPORT, self::PARTNERS];
        $premium = [...$gold, self::INSURANCE, self::HOTELS, self::LOUNGES, self::ASSISTANT];

        return match (true) {
            $segment === 'business' => [...$base, self::REPORTS, self::STAFF],
            $segment === 'elite' => [...$premium, self::CONCIERGE, self::LIMITS],
            $segment === 'premium' => $premium,
            $rank >= 2 => $gold,
            default => $base,
        };
    }

    // A223 · картинки серии Infinite (visa.com/ru-kz/sites/infinite-series) лежат у нас: public/images/tiers/
    private static function visaImg(string $file): array
    {
        return ['badge' => self::VISA_IMG.$file];
    }

    private static function ladders(): array
    {
        $classic = [self::CONTACTLESS, self::SECURE, self::SUPPORT, self::EMERGENCY, self::PARTNERS];
        $gold = [...$classic, self::MORE_PARTNERS];
        $platinum = [...$gold, self::INSURANCE, self::HOTELS, self::LOUNGES, self::ASSISTANT];
        $signature = [...$platinum, self::PRIORITY];
        $infinite = [...$signature, self::CONCIERGE, self::LIMITS, self::VIP];
        $vBiz = [self::CONTACTLESS, self::SECURE, self::REPORTS, self::STAFF, self::SUPPORT, self::TRIPS];
        $vBizPlat = [...$vBiz, self::LOUNGES, self::FAST_TRACK, self::INSURANCE, self::CLWI, self::LUXURY];

        $mcStd = [self::CONTACTLESS, self::SECURE, self::ZERO, self::PARTNERS];
        $mcGold = [...$mcStd, self::MORE_PARTNERS];
        $mcPlat = [...$mcGold, self::INSURANCE];
        $mcWorld = [...$mcPlat, self::REWARDS, self::HOTELS];
        $mcPremium = fn (string $lounges, string $fast, string $gb) => [...$mcStd, self::MORE_PARTNERS, self::REWARDS, self::HOTELS,
            self::INSURANCE.': медицина до $1 500 000', self::GADGETS, self::LOUNGES.': '.$lounges, self::FAST_TRACK.': '.$fast, self::ROAMING.': '.$gb, self::ASSISTANT];
        $mcBiz = [self::CONTACTLESS, self::SECURE, self::ZERO, self::REPORTS, self::STAFF];
        $mcImg = fn (string $id) => ['badge' => self::MC_IMG.$id];
        $vSrc = fn (string $p) => ['source' => self::VISA_KZ.$p];
        $mcSrc = ['source' => self::MC_KZ.'debit-card.html'];
        $mcPrem = ['source' => self::MC_KZ.'premium-cards.html'];

        return [
            'VISA' => [
                ['instant', 'Visa Instant', 'mass', [self::CONTACTLESS, self::SECURE, self::INSTANT]],
                ['electron', 'Visa Electron', 'mass', [self::CONTACTLESS, self::SECURE, self::ONLINE_AUTH]],
                ['classic', 'Visa Classic', 'mass', $classic, self::visaImg('visa-classic-800x450.png') + $vSrc('find-a-card/classic.html')],
                ['rewards', 'Visa Rewards', 'mass', [...$classic, self::REWARDS]],
                ['gold', 'Visa Gold', 'mass', $gold, self::visaImg('visa-gold-800x450.png') + $vSrc('find-a-card/gold.html')],
                ['platinum', 'Visa Platinum', 'premium', $platinum, self::visaImg('visa-platinum-800x450.png') + $vSrc('find-a-card/platinum.html')],
                ['signature', 'Visa Signature', 'premium', $signature, self::visaImg('visa-signature-800x450.png') + $vSrc('find-a-card/signature.html')],
                ['infinite', 'Visa Infinite', 'elite', $infinite, ['badge' => '/images/tiers/visa-infinite.webp', 'source' => 'https://www.visa.com/ru-kz/sites/infinite-series']],
                ['infinite_privilege', 'Visa Infinite Privilege', 'elite', [...$infinite, self::FAST_TRACK], ['badge' => '/images/tiers/visa-infinite-privilege.webp', 'source' => 'https://www.visa.com/ru-kz/sites/infinite-series']],
                ['infinite_private', 'Visa Infinite Private', 'elite', [...$infinite, self::FAST_TRACK, self::INVITE], ['badge' => '/images/tiers/visa-infinite-private.webp', 'source' => 'https://www.visa.com/ru-kz/sites/infinite-series']],
                ['business', 'Visa Business', 'business', $vBiz, self::visaImg('visa-business-800x450.png') + $vSrc('commercial-visa-cards/visa-business.html')],
                ['corporate', 'Visa Corporate', 'business', $vBiz],
                ['platinum_business', 'Visa Platinum Business', 'business', $vBizPlat, self::visaImg('visa-platinum-business-800x450.png') + $vSrc('commercial-visa-cards/visa-platinum-business.html')],
                ['signature_business', 'Visa Signature Business', 'business', $vBizPlat, self::visaImg('visa-signature-business-800x450.png') + $vSrc('commercial-visa-cards/visa-signature-business.html')],
                ['infinite_business', 'Visa Infinite Business', 'business', [...$vBizPlat, self::CONCIERGE, self::LIMITS]],
            ],
            'MASTERCARD' => [
                ['maestro', 'Mastercard Maestro', 'mass', [self::CONTACTLESS, self::SECURE, self::ONLINE_AUTH, self::ZERO]],
                ['standard', 'Mastercard Standard', 'mass', $mcStd, $mcImg('dm-aid--50dfb2ad-2d66-4944-82de-354007f054d2/mc-card-hrz-lmc-standard-touch-teal-1280x720.jpg?preferwebp=true&quality=82') + $mcSrc],
                ['gold', 'Mastercard Gold', 'mass', $mcGold, $mcImg('dm-aid--24197554-e6a3-40a6-b872-322fc6e975d7/mc-card-hrz-lmc-gold-touch-1280x720.jpg?preferwebp=true&quality=82') + $mcSrc],
                ['titanium', 'Mastercard Titanium', 'mass', $mcGold],
                ['platinum', 'Mastercard Platinum', 'premium', $mcPlat, $mcImg('dm-aid--7aa40c26-570a-44b1-a931-6534a3183cb4/mc-card-hrz-lmc-platinum-touch-gray-1280x720.jpg?preferwebp=true&quality=82') + $mcSrc],
                ['world', 'Mastercard World', 'premium', $mcWorld, $mcImg('dm-aid--d2570a3a-68d2-4c90-b937-6dc246eae1dc/mc-card-hrz-lmc-world-touch-rose-gold-1280x720.jpg?preferwebp=true&quality=82') + $mcSrc],
                ['world_black', 'Mastercard World Black Edition', 'elite', $mcPremium('10 визитов в год', '10 проходов в год', '1 ГБ'), $mcImg('dm-aid--6499f007-1b7b-4227-95e3-388cd7dbbba0/mc-card-hrz-lmc-black-touch-1280x720.jpg?preferwebp=true&quality=82') + $mcPrem],
                ['world_elite', 'Mastercard World Elite', 'elite', $mcPremium('без лимита', 'без лимита', '3 ГБ'), $mcImg('dm-aid--5cbda60c-13f8-4bf7-96e2-4aa4ac7dfa84/mc-card-hrz-lmc-world-elite-touch-1280x720.jpg?preferwebp=true&quality=82') + $mcPrem],
                ['world_legend', 'Mastercard World Legend', 'elite', $mcPremium('без лимита + 5 визитов гостей в год', 'без лимита + 5 проходов гостей в год', '3 ГБ'), $mcImg('dm-aid--3aa46bc3-27b5-47b4-a04e-3c6db460f0c9/mc-card-hrz-lmc-world-legend-1280x720.png?preferwebp=true&quality=82') + $mcPrem],
                ['business', 'Mastercard Business', 'business', $mcBiz],
                ['corporate', 'Mastercard Corporate', 'business', $mcBiz],
                ['business_platinum', 'Mastercard Platinum Business', 'business', [...$mcBiz, self::INSURANCE, self::LOUNGES]],
                ['world_business', 'Mastercard World Business', 'business', [...$mcBiz, self::INSURANCE, self::LOUNGES, self::HOTELS]],
                ['world_elite_business', 'Mastercard World Elite Business', 'business', [...$mcBiz, self::INSURANCE, self::LOUNGES, self::HOTELS, self::FAST_TRACK, self::CONCIERGE]],
            ],
            'UNIONPAY' => [['classic', 'UnionPay Classic', 'mass'], ['gold', 'UnionPay Gold', 'mass'], ['platinum', 'UnionPay Platinum', 'premium'], ['diamond', 'UnionPay Diamond', 'elite'],
                ['business', 'UnionPay Business', 'business']],
            'MIR' => [['classic', 'Мир Классическая', 'mass'], ['privilege', 'Мир Привилегия', 'premium'], ['privilege_plus', 'Мир Привилегия Плюс', 'elite'], ['supreme', 'Мир Supreme', 'elite']],
            'AMEX' => [['green', 'American Express Green', 'mass'], ['gold', 'American Express Gold', 'premium'], ['platinum', 'American Express Platinum', 'elite'], ['centurion', 'American Express Centurion', 'elite', null, ['description' => self::INVITE]],
                ['business_gold', 'American Express Business Gold', 'business'], ['business_platinum', 'American Express Business Platinum', 'business']],
            'JCB' => [['standard', 'JCB Standard', 'mass'], ['gold', 'JCB Gold', 'mass'], ['platinum', 'JCB Platinum', 'premium'], ['the_class', 'JCB The Class', 'elite', null, ['description' => self::INVITE]]],
            'ELCART' => [['classic', 'Элкарт', 'mass']],
            'HUMO' => [['classic', 'Humo', 'mass']],
            'UZCARD' => [['classic', 'Uzcard', 'mass']],
            'BELKART' => [['classic', 'БЕЛКАРТ', 'mass'], ['premium', 'БЕЛКАРТ-Премиум', 'premium']],
            'DISCOVER' => [['standard', 'Discover it', 'mass']],
            'DINERS' => [['classic', 'Diners Club Classic', 'mass'], ['premium', 'Diners Club Premium', 'premium']],
            'RUPAY' => [['classic', 'RuPay Classic', 'mass'], ['platinum', 'RuPay Platinum', 'premium'], ['select', 'RuPay Select', 'elite']],
            'TROY' => [['classic', 'Troy', 'mass']],
            'ELO' => [['classic', 'Elo', 'mass'], ['grafite', 'Elo Grafite', 'premium'], ['nanquim', 'Elo Nanquim', 'elite']],
            'ARCA' => [['classic', 'ArCa', 'mass']],
            'PROSTIR' => [['classic', 'ПРОСТІР', 'mass']],
            'KORTIMILLI' => [['classic', 'Корти Миллӣ', 'mass']],
        ];
    }
}
