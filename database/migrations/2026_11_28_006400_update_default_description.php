<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

/** A64 · Описание сайта по умолчанию — про банки вообще, а не про депозиты (только если стоит старое). */
return new class extends Migration
{
    private const OLD = 'Ставки по депозитам, карты, кредиты, рейтинги и новости банков.';

    private const NEW = 'Новости и аналитика о банках: вклады, карты, пакеты услуг, платёжные системы, кредиты, рейтинги и отзывы.';

    public function up(): void
    {
        $this->swap(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->swap(self::NEW, self::OLD);
    }

    private function swap(string $from, string $to): void
    {
        $row = Setting::query()->where('key', 'site.description')->first();
        if ($row && $row->value === $from) {
            $row->update(['value' => $to]);
            Cache::forget(\App\Support\Settings::CACHE_KEY);
        }
    }
};
