<?php

namespace App\Support\Reference;

use Database\Seeders\PaymentSystemSeeder;

/**
 * A181 · Справочник платёжных систем и уровней карт для автозаполнения в админке.
 * Основа — справочник сидера (A30, PaymentSystemSeeder::data()), сверху — системы, которых в базе по умолчанию нет.
 * Уровни — полные линейки из CardTierLadders (A200).
 */
final class PaymentSystemCatalog
{
    /** Системы, которых нет в стартовом наборе. */
    private const EXTRA = [
        ['code' => 'DISCOVER', 'name' => 'Discover', 'scope' => 'international', 'home_country' => 'US', 'color' => '#FF6000', 'color_2' => '#231F20', 'founded_year' => 1985,
            'headquarters' => 'Риверуудс, Иллинойс, США', 'website' => 'https://www.discover.com', 'wallets' => ['apple_pay', 'google_pay', 'samsung_pay'], 'meta' => ['mark' => 'DISC'],
            'description' => 'Американская платёжная система; за пределами США принимается по партнёрским сетям (Diners Club, UnionPay, JCB).'],
        ['code' => 'DINERS', 'name' => 'Diners Club International', 'short_name' => 'Diners Club', 'scope' => 'international', 'home_country' => 'US', 'color' => '#0079BE', 'color_2' => '#004A80', 'founded_year' => 1950,
            'headquarters' => 'Риверуудс, Иллинойс, США', 'website' => 'https://www.dinersclub.com', 'meta' => ['mark' => 'DC'], 'aliases' => ['Diners'],
            'description' => 'Первая в мире карта для оплаты в ресторанах; сеть входит в Discover Global Network.'],
        ['code' => 'RUPAY', 'name' => 'RuPay', 'scope' => 'national', 'home_country' => 'IN', 'countries' => ['IN'], 'color' => '#097A44', 'color_2' => '#F37021', 'founded_year' => 2012,
            'headquarters' => 'Мумбаи, Индия', 'website' => 'https://www.npci.org.in', 'meta' => ['mark' => 'RP'],
            'description' => 'Национальная платёжная система Индии (оператор — NPCI).'],
        ['code' => 'TROY', 'name' => 'Troy', 'scope' => 'national', 'home_country' => 'TR', 'countries' => ['TR'], 'color' => '#00A6A6', 'color_2' => '#1D2A4D', 'founded_year' => 2016,
            'headquarters' => 'Стамбул, Турция', 'website' => 'https://www.troyodeme.com', 'description' => 'Национальная платёжная система Турции (оператор — BKM).'],
        ['code' => 'ELO', 'name' => 'Elo', 'scope' => 'national', 'home_country' => 'BR', 'countries' => ['BR'], 'color' => '#000000', 'color_2' => '#FFCB05', 'founded_year' => 2011,
            'headquarters' => 'Сан-Паулу, Бразилия', 'website' => 'https://www.elo.com.br', 'description' => 'Бразильская национальная платёжная система.'],
        ['code' => 'ARCA', 'name' => 'ArCa', 'scope' => 'national', 'home_country' => 'AM', 'countries' => ['AM'], 'color' => '#D52B1E', 'color_2' => '#0033A0',
            'headquarters' => 'Ереван, Армения', 'website' => 'https://www.arca.am', 'aliases' => ['АрКа'], 'description' => 'Национальная платёжная система Армении.'],
        ['code' => 'PROSTIR', 'name' => 'ПРОСТІР', 'short_name' => 'Простір', 'scope' => 'national', 'home_country' => 'UA', 'countries' => ['UA'], 'color' => '#0057B7', 'color_2' => '#FFD700',
            'headquarters' => 'Киев, Украина', 'website' => 'https://prostir.gov.ua', 'meta' => ['mark' => 'ПР'], 'aliases' => ['Prostir'], 'description' => 'Национальная платёжная система Украины (оператор — НБУ).'],
        ['code' => 'KORTIMILLI', 'name' => 'Корти Миллӣ', 'short_name' => 'Корти Милли', 'scope' => 'national', 'home_country' => 'TJ', 'countries' => ['TJ'], 'color' => '#006600', 'color_2' => '#CC0000',
            'headquarters' => 'Душанбе, Таджикистан', 'meta' => ['mark' => 'КМ'], 'aliases' => ['Korti Milli'], 'description' => 'Национальная платёжная система Таджикистана.'],
    ];

    /** @return array<string, array> код системы → значения полей системы + 'tiers' => [код уровня => значения уровня] */
    public static function all(): array
    {
        static $all;
        if ($all) {
            return $all;
        }
        foreach ([...PaymentSystemSeeder::data(), ...self::EXTRA] as $ps) {
            $ps += ['slug' => strtolower($ps['code']), 'short_name' => null, 'countries' => null, 'aliases' => null];
            $ps['tiers'] = collect(CardTierLadders::for($ps['code']))->keyBy('code')->all(); // A200 · полные линейки
            $all[$ps['code']] = $ps;
        }

        return $all;
    }
}
