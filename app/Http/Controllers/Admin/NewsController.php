<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewsItem;
use App\Models\NewsSource;
use App\Services\News\NewsCollector;
use App\Support\AdminScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/** A101 · Действия с новостями рынка: собрать источник сейчас, проверить настройки без записи, модерация одной новости, «в журнал». */
class NewsController extends Controller
{
    public function run(NewsSource $source, NewsCollector $news): RedirectResponse
    {
        $this->authorizeCountry($source->country_id);
        @set_time_limit(120);
        $r = $news->run($source, true);
        if ($r['error']) {
            return back()->withErrors(['news' => 'Не собрано: '.$r['error']]);
        }

        return back()->with('status', "Собрано: новых {$r['new']}, уже были {$r['seen']}, отфильтровано {$r['filtered']}, старых {$r['old']}, повторов {$r['duplicates']}");
    }

    /** A106 · Все включённые источники (страны сотрудника) — сейчас, без ожидания интервала. */
    public function runAll(NewsCollector $news): RedirectResponse
    {
        @set_time_limit(600);
        $sources = app(AdminScope::class)->apply(NewsSource::query()->active()->orderBy('sort'), 'country_id', true)->get();
        $runs = $sources->map(fn (NewsSource $s) => ['name' => $s->name] + $news->run($s, true))->all();
        $new = array_sum(array_column($runs, 'new'));
        $failed = count(array_filter($runs, fn ($r) => $r['error']));

        return back()->with('news_runs', $runs)->with('status', "Собрано из {$sources->count()} источников: новых {$new}".($failed ? ", с ошибкой {$failed}" : '').($new ? ' — они ждут проверки в «Новостях рынка»' : ''));
    }

    public function preview(NewsSource $source, NewsCollector $news): RedirectResponse
    {
        $this->authorizeCountry($source->country_id);
        try {
            $items = $news->preview($source);
        } catch (Throwable $e) {
            return back()->withErrors(['news' => 'Проверка не прошла: '.$e->getMessage()]);
        }

        return back()->with('status', 'Источник отвечает: найдено '.count($items).' новостей (показаны ниже)')->with('news_preview', array_map(
            fn ($i) => ['title' => $i['title'], 'url' => $i['url'], 'date' => $i['published_at']?->toDateTimeString(), 'passes' => $i['passes'], 'summary' => $i['summary'], 'links' => $i['banks'],
                'verdict' => $i['verdict'], 'topic' => $i['topic'], 'flags' => \App\Services\News\NewsTriage::flagLabels($i['flags'])], $items)); // A232
    }

    public function moderate(Request $request, NewsItem $item): RedirectResponse
    {
        $this->authorizeCountry($item->country_id);
        $data = $request->validate(['status' => ['required', 'in:published,rejected,pending']]);
        $item->update(['status' => $data['status'], 'moderated_by' => auth()->id(), 'moderated_at' => now()]);

        return back()->with('status', 'Новость: '.mb_strtolower(NewsItem::STATUSES[$data['status']]));
    }

    public function draft(NewsItem $item, NewsCollector $news): RedirectResponse
    {
        $this->authorizeCountry($item->country_id);
        $post = $news->toDraft($item, (int) auth()->id());

        return redirect()->route('admin.resource.edit', ['posts', $post->id])->with('status', 'Черновик публикации создан — перепишите текст своими словами');
    }

    private function authorizeCountry(?int $countryId): void
    {
        $allowed = app(AdminScope::class)->allowed();
        abort_if($allowed !== null && $countryId && ! in_array($countryId, $allowed, true), 404);
    }
}
