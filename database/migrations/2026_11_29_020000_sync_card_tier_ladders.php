<?php

use Database\Seeders\PaymentSystemSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * A220 · Полные линейки уровней карт на уже установленном сайте: недостающие уровни Visa, Mastercard и других систем
 * добавляются, у имеющихся место в линейке (level) пересчитывается по новой шкале без потолка «из 6».
 * Правки админа (свои привилегии, значок, описание) не трогаются; повторный запуск ничего не дублирует.
 */
return new class extends Migration
{
    public function up(): void
    {
        PaymentSystemSeeder::syncTiers();
    }

    public function down(): void
    {
        // уровни остаются: их могли уже привязать к картам
    }
};
