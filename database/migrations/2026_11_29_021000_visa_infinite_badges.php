<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A223 · Значки серии Visa Infinite — картинки карт с visa.com (серия Infinite), сохранены в public/images/tiers/.
 * Ставятся, где значка нет или стоит прежняя ссылка на сайт Visa; свой загруженный значок админа не трогается.
 */
return new class extends Migration
{
    private const OLD = 'https://www.visa.com.kz/dam/VCOM/regional/cemea/generic-cemea/pay-with-visa/find-a-card/cards/visa-infinite-800x450.png';

    public function up(): void
    {
        $visa = DB::table('payment_systems')->where('code', 'VISA')->value('id');
        if (! $visa) {
            return;
        }
        foreach (['infinite' => 'visa-infinite', 'infinite_privilege' => 'visa-infinite-privilege', 'infinite_private' => 'visa-infinite-private'] as $code => $file) {
            DB::table('card_tiers')->where('payment_system_id', $visa)->where('code', $code)
                ->where(fn ($q) => $q->whereNull('badge')->orWhere('badge', '')->orWhere('badge', self::OLD))
                ->update(['badge' => '/images/tiers/'.$file.'.webp', 'updated_at' => now()]);
        }
    }

    public function down(): void {}
};
