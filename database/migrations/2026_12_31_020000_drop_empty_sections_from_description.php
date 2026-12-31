<?php

use App\Models\Setting;
use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;

/**
 * A613 · Описание сайта (поиск, соцсети, RSS) больше не обещает кредиты, пакеты и отзывы: пустые разделы скрыты (A606).
 * Меняется только прежний текст по умолчанию, свой текст админа не трогаем.
 */
return new class extends Migration
{
    private const OLD = 'Новости и аналитика о банках: вклады, карты, пакеты услуг, платёжные системы, кредиты, рейтинги и отзывы.';

    private const NEW = 'Новости и аналитика о банках: вклады, карты, платёжные системы, рейтинги.';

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
            app(Settings::class)->flush();
        }
    }
};
