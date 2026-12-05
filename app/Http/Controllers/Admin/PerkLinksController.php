<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Perk;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** A288 · Где есть плюшка: список целиком из формы рядом с плюшкой — карты, пакеты, уровни, системы, банки с условиями. */
class PerkLinksController extends Controller
{
    public function update(Request $request, Perk $perk): RedirectResponse
    {
        $data = $request->validate([
            'links' => ['nullable', 'array', 'max:500'],
            'links.*.key' => ['required', 'string', 'max:200', 'regex:/^[a-z_]+:[A-Za-z0-9_-]+$/'],
            'links.*.terms' => ['nullable', 'string', 'max:255'],
            'links.*.visits' => ['nullable', 'integer', 'min:0', 'max:999'],
            'links.*.unlimited' => ['nullable', 'boolean'],
        ]);
        $kept = [];
        $missing = 0;
        DB::transaction(function () use ($data, $perk, &$kept, &$missing) {
            foreach ($data['links'] ?? [] as $row) {
                $type = strtok($row['key'], ':');
                $model = in_array($type, Perk::LINKABLE, true) ? Post::resolveLink($row['key']) : null;
                if (! $model) {
                    $missing++;

                    continue;
                }
                $kept[] = $perk->links()->updateOrCreate(
                    ['linkable_type' => $type, 'linkable_id' => $model->getKey()],
                    ['terms' => trim((string) ($row['terms'] ?? '')) ?: null, 'visits' => ($row['visits'] ?? '') === '' ? null : (int) $row['visits'],
                        'is_unlimited' => (bool) ($row['unlimited'] ?? false)],
                )->id;
            }
            $perk->links()->whereNotIn('id', $kept ?: [0])->delete();
        });

        return back()->with('status', 'Где есть «'.$perk->name.'»: '.count($kept).($missing ? ", не найдено: {$missing}" : ''));
    }
}
