<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

/** A56 · Новый слоган по умолчанию — только если на сайте стоит старый (свой слоган админа не трогаем). */
return new class extends Migration
{
    private const OLD = 'Banq of Bank — всё о банках';

    private const NEW = 'Всё о банках, про банки и иже с ними';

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
        $row = Setting::query()->where('key', 'site.tagline')->first();
        if ($row && $row->value === $from) {
            $row->update(['value' => $to]);
            Cache::forget(\App\Support\Settings::CACHE_KEY);
        }
    }
};
