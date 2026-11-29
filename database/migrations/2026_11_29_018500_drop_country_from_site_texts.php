<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

/**
 * A185 · Слоган и описание без страны. Сайты, установленные с самыми первыми значениями
 * по умолчанию («… о банках Казахстана»), их так и держали: миграции A56/A64 искали
 * уже укороченные варианты. Меняем только эти старые тексты, свой текст админа не трогаем.
 */
return new class extends Migration
{
    private const SWAPS = [
        'site.tagline' => [
            'Banq of Bank — всё о банках Казахстана' => 'Всё о банках, про банки и иже с ними',
        ],
        'site.description' => [
            'Ставки по депозитам, карты, кредиты, рейтинги и новости банков Казахстана.' => 'Новости и аналитика о банках: вклады, карты, пакеты услуг, платёжные системы, кредиты, рейтинги и отзывы.',
        ],
    ];

    public function up(): void
    {
        foreach (self::SWAPS as $key => $pairs) {
            foreach ($pairs as $old => $new) {
                $this->swap($key, $old, $new);
            }
        }
    }

    public function down(): void
    {
        // назад не возвращаем: привязка к стране в слогане — ошибка, а не настройка
    }

    private function swap(string $key, string $from, string $to): void
    {
        $row = Setting::query()->where('key', $key)->first();
        if ($row && $row->value === $from) {
            $row->update(['value' => $to]);
            Cache::forget(\App\Support\Settings::CACHE_KEY);
        }
    }
};
