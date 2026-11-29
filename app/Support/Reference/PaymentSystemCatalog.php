<?php

namespace App\Support\Reference;

use Database\Seeders\PaymentSystemSeeder;

/**
 * A181 · Справочник платёжных систем и уровней карт для автозаполнения в админке.
 * Основа — справочник сидера (A30, App\Database\Seeders\PaymentSystemSeeder::data()), сверху — системы и уровни,
 * которых в базе по умолчанию нет. Привилегии уровня — типичный набор ступени; точные условия задаёт банк-эмитент.
 */
final class PaymentSystemCatalog
{
    /** Системы, которых нет в стартовом наборе. */
    private const EXTRA = [
        ['code' => 'DISCOVER', 'name' => 'Discover', 'scope' => 'international', 'home_country' => 'US', 'color' => '#FF6000', 'color_2' => '#231F20', 'founded_year' => 1985,
            'headquarters' => 'Риверуудс, Иллинойс, США', 'website' => 'https://www.discover.com', 'wallets' => ['apple_pay', 'google_pay', 'samsung_pay'], 'meta' => ['mark' => 'DISC'],
            'description' => 'Американская платёжная система; за пределами США принимается по партнёрским сетям (Diners Club, UnionPay, JCB).',
            'tiers' => [['standard', 'Discover it', 1, 'mass']]],
        ['code' => 'DINERS', 'name' => 'Diners Club International', 'short_name' => 'Diners Club', 'scope' => 'international', 'home_country' => 'US', 'color' => '#0079BE', 'color_2' => '#004A80', 'founded_year' => 1950,
            'headquarters' => 'Риверуудс, Иллинойс, США', 'website' => 'https://www.dinersclub.com', 'meta' => ['mark' => 'DC'], 'aliases' => ['Diners'],
            'description' => 'Первая в мире карта для оплаты в ресторанах; сеть входит в Discover Global Network.',
            'tiers' => [['classic', 'Diners Club Classic', 2, 'mass'], ['premium', 'Diners Club Premium', 4, 'premium']]],
        ['code' => 'RUPAY', 'name' => 'RuPay', 'scope' => 'national', 'home_country' => 'IN', 'countries' => ['IN'], 'color' => '#097A44', 'color_2' => '#F37021', 'founded_year' => 2012,
            'headquarters' => 'Мумбаи, Индия', 'website' => 'https://www.npci.org.in', 'meta' => ['mark' => 'RP'],
            'description' => 'Национальная платёжная система Индии (оператор — NPCI).',
            'tiers' => [['classic', 'RuPay Classic', 1, 'mass'], ['platinum', 'RuPay Platinum', 3, 'premium'], ['select', 'RuPay Select', 5, 'elite']]],
        ['code' => 'TROY', 'name' => 'Troy', 'scope' => 'national', 'home_country' => 'TR', 'countries' => ['TR'], 'color' => '#00A6A6', 'color_2' => '#1D2A4D', 'founded_year' => 2016,
            'headquarters' => 'Стамбул, Турция', 'website' => 'https://www.troyodeme.com', 'description' => 'Национальная платёжная система Турции (оператор — BKM).',
            'tiers' => [['classic', 'Troy', 1, 'mass']]],
        ['code' => 'ELO', 'name' => 'Elo', 'scope' => 'national', 'home_country' => 'BR', 'countries' => ['BR'], 'color' => '#000000', 'color_2' => '#FFCB05', 'founded_year' => 2011,
            'headquarters' => 'Сан-Паулу, Бразилия', 'website' => 'https://www.elo.com.br', 'description' => 'Бразильская национальная платёжная система.',
            'tiers' => [['classic', 'Elo', 1, 'mass'], ['grafite', 'Elo Grafite', 3, 'premium'], ['nanquim', 'Elo Nanquim', 5, 'elite']]],
        ['code' => 'ARCA', 'name' => 'ArCa', 'scope' => 'national', 'home_country' => 'AM', 'countries' => ['AM'], 'color' => '#D52B1E', 'color_2' => '#0033A0',
            'headquarters' => 'Ереван, Армения', 'website' => 'https://www.arca.am', 'aliases' => ['АрКа'], 'description' => 'Национальная платёжная система Армении.',
            'tiers' => [['classic', 'ArCa', 1, 'mass']]],
        ['code' => 'PROSTIR', 'name' => 'ПРОСТІР', 'short_name' => 'Простір', 'scope' => 'national', 'home_country' => 'UA', 'countries' => ['UA'], 'color' => '#0057B7', 'color_2' => '#FFD700',
            'headquarters' => 'Киев, Украина', 'website' => 'https://prostir.gov.ua', 'meta' => ['mark' => 'ПР'], 'aliases' => ['Prostir'], 'description' => 'Национальная платёжная система Украины (оператор — НБУ).',
            'tiers' => [['classic', 'ПРОСТІР', 1, 'mass']]],
        ['code' => 'KORTIMILLI', 'name' => 'Корти Миллӣ', 'short_name' => 'Корти Милли', 'scope' => 'national', 'home_country' => 'TJ', 'countries' => ['TJ'], 'color' => '#006600', 'color_2' => '#CC0000',
            'headquarters' => 'Душанбе, Таджикистан', 'meta' => ['mark' => 'КМ'], 'aliases' => ['Korti Milli'], 'description' => 'Национальная платёжная система Таджикистана.',
            'tiers' => [['classic', 'Корти Миллӣ', 1, 'mass']]],
    ];

    /** Уровни, которых нет в стартовом наборе систем: код системы → [[код, название, ступень, сегмент]]. */
    private const EXTRA_TIERS = [
        'VISA' => [['electron', 'Visa Electron', 1, 'mass'], ['infinite_privilege', 'Visa Infinite Privilege', 6, 'elite'], ['platinum_business', 'Visa Platinum Business', 3, 'business'],
            ['signature_business', 'Visa Signature Business', 4, 'business'], ['infinite_business', 'Visa Infinite Business', 5, 'business'], ['corporate', 'Visa Corporate', 2, 'business']],
        'MASTERCARD' => [['world_black', 'Mastercard World Black Edition', 5, 'elite'], ['world_legend', 'Mastercard World Legend', 6, 'elite'],
            ['business_platinum', 'Mastercard Platinum Business', 3, 'business'], ['corporate', 'Mastercard Corporate', 2, 'business']],
        'UNIONPAY' => [['business', 'UnionPay Business', 2, 'business']],
    ];

    /** @return array<string, array> код системы → значения полей системы + 'tiers' => [код уровня => значения уровня] */
    public static function all(): array
    {
        static $all;
        if ($all) {
            return $all;
        }
        $base = PaymentSystemSeeder::data();
        // типичные привилегии по сегменту и ступени — с уровней Visa стартового набора
        $visa = collect($base[0]['tiers'])->keyBy(0);
        $privileges = fn (int $level, string $segment) => match (true) {
            $segment === 'business' => $visa['business'][4],
            $segment === 'elite' => $visa['infinite'][4],
            $segment === 'premium' => $visa['platinum'][4],
            $level >= 2 => $visa['gold'][4],
            default => $visa['classic'][4],
        };

        foreach ([...$base, ...self::EXTRA] as $ps) {
            $tiers = [...$ps['tiers'], ...(self::EXTRA_TIERS[$ps['code']] ?? [])];
            unset($ps['tiers']);
            $ps += ['slug' => strtolower($ps['code']), 'short_name' => null, 'countries' => null, 'aliases' => null];
            $ps['tiers'] = collect($tiers)->mapWithKeys(fn ($t) => [$t[0] => [
                'code' => $t[0], 'name' => $t[1], 'level' => $t[2], 'segment' => $t[3],
                'privileges' => $t[4] ?? $privileges($t[2], $t[3]),
            ]])->all();
            $all[$ps['code']] = $ps;
        }

        return $all;
    }
}
