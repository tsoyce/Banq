<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Support\Reference\CardTierLadders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A30 · Справочник платёжных систем и уровней карт. Вызывается из миграции 2026_11_27_003000 и повторно безопасен
 * (системы — только недостающие; уровни — syncTiers(), A200). Линейки уровней — App\Support\Reference\CardTierLadders.
 * Править и дополнять — в админке или через обмен данными (payment_systems, card_tiers).
 */
class PaymentSystemSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        foreach (self::data() as $i => $ps) {
            $row = array_merge(['short_name' => null, 'home_country' => null, 'countries' => null, 'color_2' => null, 'founded_year' => null, 'headquarters' => null, 'wallets' => null, 'meta' => null, 'aliases' => null], $ps);
            foreach (['countries', 'wallets', 'meta', 'aliases'] as $j) {
                $row[$j] = $row[$j] === null ? null : json_encode($row[$j], JSON_UNESCAPED_UNICODE);
            }
            $row += ['slug' => strtolower($ps['code']), 'is_active' => true, 'sort' => ($i + 1) * 10];

            if (DB::table('payment_systems')->where('code', $ps['code'])->exists()) {
                continue; // справочник уже есть — правки админа не трогаем
            }
            DB::table('payment_systems')->insert($row + ['created_at' => $now, 'updated_at' => $now]);
        }
        self::syncTiers();
    }

    /**
     * A200 · Довести уровни карт в базе до линеек справочника (App\Support\Reference\CardTierLadders): недостающие добавить,
     * у найденных (по коду или названию, с названием системы и без) — выставить место в линейке и порядок.
     * Привилегии, значок, описание и ссылку на источник заполняет только там, где пусто или стоит прежний набор сидера,
     * — правки админа не трогает. Повторный запуск ничего не дублирует.
     */
    public static function syncTiers(): void
    {
        $now = now();
        $hasBadge = Schema::hasColumn('card_tiers', 'badge');
        $old = self::oldDefaults();
        $norm = fn (?string $v) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $v));

        foreach (DB::table('payment_systems')->whereIn('code', CardTierLadders::systems())->get() as $ps) {
            $strip = function (string $name) use ($ps, $norm) {
                foreach (array_filter([$ps->name, $ps->short_name]) as $prefix) {
                    if (mb_stripos($name, $prefix.' ') === 0) {
                        return $norm(mb_substr($name, mb_strlen($prefix)));
                    }
                }

                return $norm($name);
            };
            $existing = DB::table('card_tiers')->where('payment_system_id', $ps->id)->get();
            $taken = [];

            foreach (CardTierLadders::for($ps->code) as $i => $t) {
                $found = $existing->first(fn ($e) => ! isset($taken[$e->id]) && ($norm($e->code) === $norm($t['code']) || $norm($e->name) === $norm($t['name']) || $strip($e->name) === $strip($t['name'])));
                $sort = ($i + 1) * 10;
                $meta = isset($t['source']) ? ['source' => $t['source']] : null;

                if (! $found) {
                    $slug = $ps->slug.'-'.str_replace('_', '-', $t['code']);
                    if (DB::table('card_tiers')->where('slug', $slug)->exists()) {
                        $slug .= '-'.$ps->id;
                    }
                    DB::table('card_tiers')->insert(array_filter([
                        'payment_system_id' => $ps->id, 'code' => $t['code'], 'slug' => $slug, 'name' => $t['name'], 'level' => $t['level'],
                        'segment' => $t['segment'], 'description' => $t['description'] ?? null,
                        'privileges' => json_encode($t['privileges'], JSON_UNESCAPED_UNICODE), 'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
                        'badge' => $hasBadge ? ($t['badge'] ?? null) : null,
                        'is_active' => true, 'sort' => $sort, 'created_at' => $now, 'updated_at' => $now,
                    ], fn ($v) => $v !== null));

                    continue;
                }
                $taken[$found->id] = true;

                $privileges = json_decode((string) $found->privileges, true) ?: [];
                $update = ['level' => $t['level'], 'sort' => $sort];
                if (! $privileges || in_array($privileges, $old, true)) {
                    $update['privileges'] = json_encode($t['privileges'], JSON_UNESCAPED_UNICODE);
                }
                if (! $found->description && isset($t['description'])) {
                    $update['description'] = $t['description'];
                }
                if ($hasBadge && ! $found->badge && isset($t['badge'])) {
                    $update['badge'] = $t['badge'];
                }
                $m = json_decode((string) $found->meta, true) ?: [];
                if ($meta && empty($m['source'])) {
                    $update['meta'] = json_encode($m + $meta, JSON_UNESCAPED_UNICODE);
                }
                DB::table('card_tiers')->where('id', $found->id)->update($update + ['updated_at' => $now]);
            }
        }
    }

    /** Наборы привилегий, которые ставил сидер до A200: их можно заменить новыми без потери правок админа. */
    private static function oldDefaults(): array
    {
        $base = ['Бесконтактная оплата', 'Оплата в интернете с 3-D Secure', 'Токенизация в мобильных кошельках'];
        $g = [...$base, 'Расширенная поддержка держателя 24/7', 'Экстренная замена карты и выдача наличных за рубежом', 'Скидки партнёров платёжной системы'];
        $p = [...$g, 'Консьерж-сервис', 'Доступ в бизнес-залы аэропортов (по программе банка)', 'Страхование путешествий (по программе банка)', 'Привилегии в отелях и ресторанах'];
        $e = [...$p, 'Персональный консьерж 24/7', 'Неограниченные или расширенные проходы в бизнес-залы (по программе банка)', 'Расширенное страхование путешествий и покупок', 'Статусы в программах отелей и авиакомпаний', 'Высокие лимиты операций'];

        return [$base, $g, $p, $e, [...$base, 'Разделение личных и бизнес-расходов', 'Отчёты о расходах для бухгалтерии']];
    }

    public static function data(): array
    {
        return [
            ['code' => 'VISA', 'name' => 'Visa', 'scope' => 'international', 'home_country' => 'US', 'color' => '#1A1F71', 'color_2' => '#2E5BFF', 'founded_year' => 1958,
                'headquarters' => 'Сан-Франциско, США', 'website' => 'https://www.visa.com', 'wallets' => ['apple_pay', 'google_pay', 'samsung_pay', 'garmin_pay'],
                'description' => 'Крупнейшая по числу карт международная платёжная система. Принимается почти в каждой стране мира.'],
            ['code' => 'MASTERCARD', 'name' => 'Mastercard', 'scope' => 'international', 'home_country' => 'US', 'color' => '#EB001B', 'color_2' => '#F79E1B', 'founded_year' => 1966,
                'headquarters' => 'Перчейз, Нью-Йорк, США', 'website' => 'https://www.mastercard.com', 'wallets' => ['apple_pay', 'google_pay', 'samsung_pay', 'garmin_pay'], 'meta' => ['mark' => 'MC'],
                'description' => 'Вторая крупнейшая международная платёжная система; программа привилегий Priceless.'],
            ['code' => 'UNIONPAY', 'name' => 'UnionPay', 'short_name' => 'UnionPay', 'scope' => 'international', 'home_country' => 'CN', 'color' => '#E21836', 'color_2' => '#00447C', 'founded_year' => 2002,
                'headquarters' => 'Шанхай, Китай', 'website' => 'https://www.unionpayintl.com', 'wallets' => ['apple_pay', 'huawei_pay'], 'meta' => ['mark' => 'UP'], 'aliases' => ['China UnionPay', 'Юнионпэй'],
                'description' => 'Китайская платёжная система, крупнейшая в мире по объёму операций; удобна для поездок и покупок в Китае.'],
            ['code' => 'MIR', 'name' => 'Мир', 'scope' => 'national', 'home_country' => 'RU', 'countries' => ['RU'], 'color' => '#0F754E', 'color_2' => '#00B4E6', 'founded_year' => 2015,
                'headquarters' => 'Москва, Россия', 'website' => 'https://mironline.ru', 'wallets' => ['mir_pay'], 'aliases' => ['Mir'],
                'description' => 'Национальная платёжная система России (оператор — НСПК).'],
            ['code' => 'AMEX', 'name' => 'American Express', 'short_name' => 'Amex', 'scope' => 'international', 'home_country' => 'US', 'color' => '#006FCF', 'color_2' => '#00A3E0',
                'headquarters' => 'Нью-Йорк, США', 'website' => 'https://www.americanexpress.com', 'wallets' => ['apple_pay', 'google_pay'], 'meta' => ['mark' => 'AMEX'],
                'description' => 'Международная система с упором на премиальный сегмент и программу Membership Rewards.'],
            ['code' => 'JCB', 'name' => 'JCB', 'scope' => 'international', 'home_country' => 'JP', 'color' => '#0B4EA2', 'color_2' => '#00A94F', 'founded_year' => 1961,
                'headquarters' => 'Токио, Япония', 'website' => 'https://www.global.jcb', 'wallets' => ['apple_pay', 'google_pay'],
                'description' => 'Японская международная платёжная система, сильна в Азии.'],
            ['code' => 'ELCART', 'name' => 'Элкарт', 'scope' => 'national', 'home_country' => 'KG', 'countries' => ['KG'], 'color' => '#0055A5', 'color_2' => '#E30613',
                'headquarters' => 'Бишкек, Кыргызстан', 'meta' => ['mark' => 'ЭЛК'], 'aliases' => ['Elcart'],
                'description' => 'Национальная платёжная система Кыргызстана.'],
            ['code' => 'HUMO', 'name' => 'Humo', 'scope' => 'national', 'home_country' => 'UZ', 'countries' => ['UZ'], 'color' => '#00A859', 'color_2' => '#0B3D2E',
                'headquarters' => 'Ташкент, Узбекистан', 'aliases' => ['Хумо'],
                'description' => 'Национальная платёжная система Узбекистана.'],
            ['code' => 'UZCARD', 'name' => 'Uzcard', 'scope' => 'national', 'home_country' => 'UZ', 'countries' => ['UZ'], 'color' => '#1B4F9C', 'color_2' => '#0FB5AE',
                'headquarters' => 'Ташкент, Узбекистан', 'meta' => ['mark' => 'UZC'], 'aliases' => ['Узкард'],
                'description' => 'Межбанковская платёжная система Узбекистана.'],
            ['code' => 'BELKART', 'name' => 'БЕЛКАРТ', 'short_name' => 'Белкарт', 'scope' => 'national', 'home_country' => 'BY', 'countries' => ['BY'], 'color' => '#C8102E', 'color_2' => '#007A33',
                'headquarters' => 'Минск, Беларусь', 'meta' => ['mark' => 'БК'], 'aliases' => ['Belkart'],
                'description' => 'Национальная платёжная система Беларуси.'],
        ];
    }
}
