<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Media\ImageVariants;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * A565 · Сайт → Картинки: сводка WebP-копий (готово, в очереди, пропущено, вес), «Обработать сейчас» — тот же
 * проход, что у планировщика (banq:images), настройки «включено» и «качество», «Удалить копии» (откат к оригиналам).
 */
class ImagesController extends Controller
{
    public function index(Request $request, ImageVariants $images): View
    {
        $this->only($request);

        return view('admin.images.index', ['stats' => $images->stats(), 'enabled' => (bool) settings('images.webp', true),
            'quality' => (int) settings('images.quality', 80), 'webp' => function_exists('imagewebp')]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $this->only($request);
        $data = $request->validate(['quality' => ['required', 'integer', 'between:60,90']]);
        $settings->set(['images.webp' => $request->boolean('webp'), 'images.quality' => (int) $data['quality']], 'images');

        return back()->with('status', 'Сохранено');
    }

    public function run(Request $request, ImageVariants $images): RedirectResponse
    {
        $this->only($request);
        if (! settings('images.webp', true)) {
            return back()->withErrors(['run' => 'WebP выключен — включите и сохраните.']);
        }
        // Один проход за раз: планировщик и кнопка не должны писать одни и те же файлы.
        $lock = Cache::lock('banq:images:run', 120);
        if (! $lock->get()) {
            return back()->withErrors(['run' => 'Проход уже идёт — обновите страницу через минуту.']);
        }
        try {
            @set_time_limit(90);
            ini_set('memory_limit', '512M');
            $r = $images->run((int) settings('images.quality', 80), 40.0);
        } finally {
            $lock->release();
        }

        return back()->with('status', "Обработано: {$r['done']} за {$r['seconds']} с, в очереди: {$r['pending']}");
    }

    public function purge(Request $request, ImageVariants $images): RedirectResponse
    {
        $this->only($request);
        $images->purge();

        return back()->with('status', 'Копии удалены — сайт отдаёт оригиналы');
    }

    private function only(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin', 403);
    }
}
