<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A262 · Виджет «От автора» на главную. Если зона «Главная · верх» уже настраивалась в админке —
 * ставим его сразу после Hero (или первым), один раз; ненастроенная зона берёт его из набора по умолчанию.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('widgets')) {
            return;
        }
        $rows = DB::table('widgets')->where('area', 'home_top')->orderBy('sort')->orderBy('id')->get();
        if ($rows->isEmpty() || $rows->contains('type', 'author')) {
            return;
        }
        $hero = $rows->firstWhere('type', 'hero');
        $sort = $hero ? $hero->sort + 1 : 0;
        DB::table('widgets')->where('area', 'home_top')->where('sort', '>=', $sort)->increment('sort');
        DB::table('widgets')->insert([
            'area' => 'home_top', 'type' => 'author', 'title' => null, 'settings' => json_encode(['count' => 3, 'rating' => true]),
            'sort' => $sort, 'is_active' => true, 'country_id' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::forever('widgets.v', (int) Cache::get('widgets.v', 1) + 1); // как WidgetRegistry::flush()
    }

    public function down(): void
    {
        if (Schema::hasTable('widgets')) {
            DB::table('widgets')->where('area', 'home_top')->where('type', 'author')->delete();
        }
    }
};
