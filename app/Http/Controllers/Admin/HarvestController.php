<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Harvest;
use App\Models\HarvestSource;
use App\Services\Exchange\EntityRegistry;
use App\Services\Harvest\HarvestManager;
use App\Support\AdminScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * A104 · Админка → Данные → Сбор данных: очередь собранных пакетов, «было → стало», применить / отклонить,
 * собрать источник сейчас, поставить в очередь свой пакет (файл обмена).
 */
class HarvestController extends Controller
{
    public function index(Request $request, AdminScope $scope): View
    {
        $status = in_array($request->query('status'), array_keys(Harvest::STATUSES), true) ? $request->query('status') : 'pending';
        $q = Harvest::query()->with(['source.bank', 'country', 'reviewer'])->where('status', $status)->latest();
        $scope->apply($q, 'country_id', true);

        return view('admin.harvest.index', [
            'harvests' => $q->paginate(30)->withQueryString(), 'status' => $status,
            'counts' => Harvest::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'sources' => $scope->apply(HarvestSource::query()->with('bank')->orderBy('name'), 'country_id', true)->get(),
        ]);
    }

    public function show(Harvest $harvest, EntityRegistry $registry): View
    {
        $this->authorizeCountry($harvest->country_id);

        return view('admin.harvest.show', ['h' => $harvest->load(['source.bank', 'reviewer', 'import']), 'entities' => $registry->all()]);
    }

    public function apply(Harvest $harvest, HarvestManager $manager): RedirectResponse
    {
        $this->authorizeCountry($harvest->country_id);
        try {
            $manager->apply($harvest, auth()->id());
        } catch (Throwable $e) {
            return back()->withErrors(['harvest' => 'Не применено: '.$e->getMessage()]);
        }
        $t = $harvest->report['totals'] ?? [];

        return redirect()->route('admin.harvest.show', $harvest)->with('status', 'Применено: новых '.($t['created'] ?? 0).', изменено '.($t['updated'] ?? 0).($t['error'] ?? 0 ? ', с ошибкой '.$t['error'] : ''));
    }

    /** A349 · Применить всё, что на проверке, одной кнопкой (в рамках страны сотрудника). */
    public function applyAll(AdminScope $scope, HarvestManager $manager): RedirectResponse
    {
        @set_time_limit(600);
        $q = Harvest::query()->where('status', 'pending')->oldest();
        $scope->apply($q, 'country_id', true);
        $done = 0;
        $failed = [];
        foreach ($q->get() as $h) {
            try {
                $manager->apply($h, auth()->id());
                $done++;
            } catch (Throwable $e) {
                $failed[] = $h->title.': '.$e->getMessage();
            }
        }
        $back = redirect()->route('admin.harvest.index', ['status' => 'applied'])->with('status', 'Применено сборов: '.$done);

        return $failed ? $back->withErrors(['harvest' => 'Не применено: '.implode('; ', $failed)]) : $back;
    }

    public function reject(Request $request, Harvest $harvest, HarvestManager $manager): RedirectResponse
    {
        $this->authorizeCountry($harvest->country_id);
        abort_unless($harvest->status === 'pending', 422);
        $manager->reject($harvest, auth()->id(), $request->string('note')->limit(1000)->toString() ?: null);

        return redirect()->route('admin.harvest.index')->with('status', 'Сбор отклонён');
    }

    public function run(HarvestSource $source, HarvestManager $manager): RedirectResponse
    {
        $this->authorizeCountry($source->country_id);
        @set_time_limit(180);
        $r = $manager->run($source);
        if ($r['error']) {
            return back()->withErrors(['harvest' => 'Не собрано: '.$r['error']]);
        }

        return $r['harvest'] ? redirect()->route('admin.harvest.show', $r['harvest'])->with('status', 'Собрано — проверьте изменения')
            : back()->with('status', 'Собрано: изменений нет — каталог совпадает с источником');
    }

    /** Свой пакет (JSON/CSV/XLSX… в формате обмена) — в очередь проверки, как будто его собрал сборщик. */
    public function upload(Request $request, HarvestManager $manager): RedirectResponse
    {
        $data = $request->validate(['file' => ['required', 'file', 'max:20480'], 'title' => ['nullable', 'string', 'max:160'], 'country' => ['nullable', 'string', 'size:2']]);
        $file = $data['file'];
        try {
            [$bundle, $meta] = $manager->parseWithMeta((string) file_get_contents($file->getRealPath()), $file->getClientOriginalName());
            $h = $manager->queue($bundle, $data['title'] ?? $file->getClientOriginalName(), $data['country'] ?? app(AdminScope::class)->selected()?->code, $meta['sources'], null, $meta['note']);
        } catch (Throwable $e) {
            return back()->withErrors(['harvest' => 'Файл не принят: '.$e->getMessage()]);
        }

        return $h ? redirect()->route('admin.harvest.show', $h)->with('status', 'Пакет в очереди — проверьте изменения')
            : back()->with('status', 'Изменений нет — каталог уже совпадает с пакетом');
    }

    private function authorizeCountry(?int $countryId): void
    {
        $allowed = app(AdminScope::class)->allowed();
        abort_if($allowed !== null && $countryId && ! in_array($countryId, $allowed, true), 404);
    }
}
