<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A617 · Новая раскладка главной (App\Widgets\WidgetRegistry::defaults). Зона, не настроенная в админке, берёт её сама.
 * Если зоны главной записаны в базу, но совпадают с прежним набором, строки откладываются в сторону (зона «….v1», ничего не удаляется)
 * и главная переходит на новый набор. Если главную меняли руками — остаётся как есть, а новая зона «Главная · низ» — выключенной,
 * чтобы журнал, автор и разделы не повторились.
 */
return new class extends Migration
{
    private const OLD = [
        'home_top' => ['hero', 'author', 'pulse'],
        'home_main' => ['news', 'market_news', 'deposits', 'ad', 'ratings', 'products', 'journal_sections', 'journal'],
        'home_aside' => ['fx', 'trending', 'reviews', 'ad', 'actions', 'calc', 'tags'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('widgets')) {
            return;
        }
        $rows = DB::table('widgets')->whereIn('area', array_keys(self::OLD))->orderBy('sort')->orderBy('id')->get()->groupBy('area');
        if ($rows->isEmpty()) {
            $this->flush();

            return;
        }
        $untouched = $rows->every(fn ($list, $area) => $list->pluck('type')->all() === self::OLD[$area]
            && $list->every(fn ($w) => (bool) $w->is_active && $w->country_id === null));

        if ($untouched) {
            foreach (array_keys(self::OLD) as $area) {
                DB::table('widgets')->where('area', $area)->update(['area' => $area.'.v1']);
            }
        } elseif (! DB::table('widgets')->where('area', 'home_bottom')->exists()) {
            foreach (['journal' => ['count' => 6, 'tabs' => true], 'author' => ['count' => 0], 'products' => []] as $type => $settings) {
                DB::table('widgets')->insert(['area' => 'home_bottom', 'type' => $type, 'title' => null, 'settings' => json_encode($settings),
                    'sort' => DB::table('widgets')->where('area', 'home_bottom')->count(), 'is_active' => false, 'country_id' => null, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $this->flush();
    }

    public function down(): void
    {
        if (! Schema::hasTable('widgets')) {
            return;
        }
        foreach (array_keys(self::OLD) as $area) {
            if (! DB::table('widgets')->where('area', $area)->exists()) {
                DB::table('widgets')->where('area', $area.'.v1')->update(['area' => $area]);
            }
        }
        $this->flush();
    }

    private function flush(): void
    {
        Cache::forever('widgets.v', (int) Cache::get('widgets.v', 1) + 1); // как WidgetRegistry::flush()
    }
};
