<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Group\GroupConfig;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * A503 · Админка → Сайт → Группа TSOY: проекты в облаке группы, их порядок, подписи и адреса.
 * Правка сразу уходит на все сайты группы через /group/config.json (HTTP-кэш минута). Только admin.
 */
class GroupController extends Controller
{
    public function index(Request $request): View
    {
        $this->only($request);

        return view('admin.group.index', ['config' => GroupConfig::get(), 'marks' => GroupConfig::MARKS]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $this->only($request);
        $https = ['required', 'url:https', 'max:255', 'regex:/^https:\/\/[^\s"\'<>]+$/'];
        $data = $request->validate([
            'projects' => ['required', 'array', 'min:1', 'max:'.GroupConfig::MAX],
            'projects.*.id' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/', 'distinct'],
            'projects.*.mark' => ['required', Rule::in(array_keys(GroupConfig::MARKS))],
            'projects.*.name' => ['required', 'string', 'max:40'],
            'projects.*.url' => $https,
            'projects.*.ru' => ['nullable', 'string', 'max:60'],
            'projects.*.en' => ['nullable', 'string', 'max:60'],
            'author_url' => $https,
            'id_url' => $https,
            'texts' => ['required', 'array'],
            'texts.ru' => ['required', 'array'],
            'texts.en' => ['required', 'array'],
            'texts.*.group' => ['required', 'string', 'max:80'],
            'texts.*.id' => ['required', 'string', 'max:80'],
            'texts.*.author' => ['required', 'string', 'max:80'],
        ], [], ['projects.*.id' => 'метка', 'projects.*.url' => 'адрес', 'projects.*.name' => 'название']);

        $projects = array_map(fn (array $p) => [
            'id' => $p['id'], 'mark' => $p['mark'], 'name' => trim($p['name']), 'url' => rtrim($p['url'], '/'),
            'ru' => trim((string) ($p['ru'] ?? '')), 'en' => trim((string) ($p['en'] ?? '')),
        ], array_values($data['projects']));
        $texts = [];
        foreach (['ru', 'en'] as $ln) {
            $texts[$ln] = array_map('trim', array_intersect_key($data['texts'][$ln] ?? [], array_flip(['group', 'id', 'author'])));
        }

        $settings->set([
            'group.config' => ['projects' => $projects, 'author_url' => $data['author_url'], 'id_url' => $data['id_url'], 'texts' => $texts],
            'group.updated_at' => now()->toIso8601String(),
        ], 'group');

        return back()->with('status', 'Сохранено. Сайты группы подхватят правку в течение минуты.');
    }

    private function only(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin', 403);
    }
}
