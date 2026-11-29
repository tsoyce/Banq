<?php

namespace App\Http\Controllers;

use App\Models\Bank;
use App\Models\NewsItem;
use App\Models\NewsSource;
use App\Services\News\NewsCollector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A102 · Витрина «Новости рынка»: заголовки и анонсы из источников страны со ссылкой на оригинал.
 * Фильтры: тип источника (регулятор, банки, СМИ), банк. Переход на оригинал — через /news/go/{id} (счётчик, nofollow).
 */
class NewsController extends Controller
{
    public function index(Request $request, NewsCollector $collector): View
    {
        $collector->ensureFresh();
        $category = array_key_exists((string) $request->query('type'), NewsSource::CATEGORIES) ? $request->query('type') : null;
        $bank = $request->query('bank') ? Bank::query()->inCountry()->where('slug', $request->query('bank'))->first() : null;

        $q = NewsItem::query()->feed()->with('banks')
            ->when($category, fn ($q) => $q->whereHas('source', fn ($s) => $s->where('category', $category)))
            ->when($bank, fn ($q) => $q->about($bank));

        $types = NewsItem::query()->published()->forCountry()->join('news_sources', 'news_sources.id', '=', 'news_items.news_source_id')
            ->selectRaw('news_sources.category as c, count(*) as n')->groupBy('news_sources.category')->pluck('n', 'c');
        $banks = Bank::query()->inCountry()->whereExists(fn ($e) => $e->from('news_item_links')->join('news_items', 'news_items.id', '=', 'news_item_links.news_item_id')
            ->whereColumn('linkable_id', 'banks.id')->where('linkable_type', 'bank')->where('news_items.status', 'published'))->orderBy('name')->get();

        return view('news.index', ['items' => $q->paginate(30)->withQueryString(), 'category' => $category, 'bank' => $bank, 'types' => $types, 'banks' => $banks]);
    }

    public function go(NewsItem $item): RedirectResponse
    {
        abort_unless($item->status === 'published', 404);
        NewsItem::query()->whereKey($item->id)->increment('clicks');

        return redirect()->away($item->url)->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'origin');
    }
}
