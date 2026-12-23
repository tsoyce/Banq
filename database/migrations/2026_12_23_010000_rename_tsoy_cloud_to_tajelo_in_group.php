<?php

use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A599 · Проект на tajelo.ru зовётся TAJELO, а не TSOY.CLOUD. Сохранённая в «Сайт → Группа TSOY» настройка держит
 * имя у себя и перекрыла бы умолчание: меняем только имя TSOY.CLOUD (своё имя, если владелец его уже поменял, не трогаем).
 */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('settings')->where('key', 'group.config')->first();
        $cfg = $row ? json_decode((string) $row->value, true) : null;
        if (! is_array($cfg) || empty($cfg['projects'])) {
            return;
        }
        $changed = false;
        foreach ($cfg['projects'] as &$p) {
            if (($p['name'] ?? '') === 'TSOY.CLOUD') {
                $p['name'] = 'TAJELO';
                $changed = true;
            }
        }
        unset($p);
        if ($changed) {
            DB::table('settings')->where('key', 'group.config')->update(['value' => json_encode($cfg, JSON_UNESCAPED_UNICODE)]);
            DB::table('settings')->updateOrInsert(['key' => 'group.updated_at'], ['value' => json_encode(now()->toIso8601String()), 'group' => 'group']);
            app(Settings::class)->flush();
        }
    }

    public function down(): void {}
};
