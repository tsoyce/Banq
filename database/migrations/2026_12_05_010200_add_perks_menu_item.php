<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A297 · Пункт «Плюшки» в боковом меню. Если меню уже настраивалось в админке — ставим его после «Кредитов»
 * (или в конец), один раз; ненастроенное меню берёт его из набора по умолчанию (Navigation::sideGroups).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('widgets')) {
            return;
        }
        $rows = DB::table('widgets')->where('area', 'sidebar')->orderBy('sort')->orderBy('id')->get();
        $key = fn ($w) => $w->type === 'section' ? (json_decode((string) $w->settings, true)['key'] ?? null) : null;
        if ($rows->isEmpty() || $rows->contains(fn ($w) => $key($w) === 'perks')) {
            return;
        }
        $after = $rows->first(fn ($w) => $key($w) === 'loans') ?? $rows->last();
        $sort = $after->sort + 1;
        DB::table('widgets')->where('area', 'sidebar')->where('sort', '>=', $sort)->increment('sort');
        DB::table('widgets')->insert([
            'area' => 'sidebar', 'type' => 'section', 'title' => null, 'settings' => json_encode(['key' => 'perks']),
            'sort' => $sort, 'is_active' => true, 'country_id' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::forever('widgets.v', (int) Cache::get('widgets.v', 1) + 1);
    }

    public function down(): void
    {
        if (Schema::hasTable('widgets')) {
            DB::table('widgets')->where('area', 'sidebar')->where('type', 'section')->where('settings', 'like', '%"perks"%')->delete();
        }
    }
};
