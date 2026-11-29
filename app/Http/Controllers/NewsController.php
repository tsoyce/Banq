<?php

namespace App\Http\Controllers;

use App\Models\Bank;
use App\Models\NewsItem;
use App\Models\NewsSource;
use App\Services\News\NewsCollector;
use App\Services\News\NewsTriage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A102 · Витрина «Новости рынка»: заголовки и анонсы из источников страны со ссылкой на оригинал.
 * Фильтры: тип источника (регулятор, банки, СМИ), рубрика (A233), банк. A234 — «Главное» сверху, лента по дням, колонка справа. Переход на оригинал — через /news/go/{id} (счётчик, nofollow).
 */
class NewsController extends Controller
{
    public function index(Request $request, NewsCollector $collector): View
    {
        $collector->ensureFresh();
        $category = array_key_exists((string) $request->query('type'), NewsSource::CATEGORIES) ? $request->query('type') : null;
        $theme = array_key_exists((string) $request->query('theme'), NewsTriage::THEMES) ? $request->query('theme') : null; // A233
        $bank = $request->query('bank') ? Bank::query()->inCountry()->where('slug', $request->query('bank'))->first() : null;

        $q = NewsItem::query()->feed()->with('banks')
            ->when($category, fn ($q) => $q->whereHas('source', fn ($s) => $s->where('category', $category)))
            ->when($theme, fn ($q) => $q->where('theme', $theme))
            ->when($bank, fn ($q) => $q->about($bank));
        $items = $q->paginate(30)->withQueryString();

        // A234 · Главное: на первой странице — ведущая новость и три следом (с картинкой — вперёд), дальше лента по дням.
        $top = collect();
        $rest = $items->getCollection();
        if ($items->onFirstPage() && $rest->count() >= 4) {
            $fresh = $rest->filter(fn ($n) => $n->is_pinned || $n->published_at?->gt(now()->subDays(2)));
            $lead = $fresh->first(fn ($n) => $n->is_pinned) ?? $fresh->first(fn ($n) => $n->image_url) ?? $rest->first();
            $top = collect([$lead])->merge($rest->reject(fn ($n) => $n->id === $lead->id)->take(3));
            $rest = $rest->reject(fn ($n) => $top->contains('id', $n->id))->values();
        }
        $days = $rest->groupBy(fn ($n) => ($n->published_at ?? $n->created_at)->toDateString());

        $base = fn () => NewsItem::query()->published()->forCountry();
        $types = $base()->join('news_sources', 'news_sources.id', '=', 'news_items.news_source_id')
            ->selectRaw('news_sources.category as c, count(*) as n')->groupBy('news_sources.category')->pluck('n', 'c');
        $themes = $base()->whereNotNull('theme')->selectRaw('theme, count(*) as n')->groupBy('theme')->pluck('n', 'theme');
        $banks = Bank::query()->inCountry()->select('banks.*')
            ->selectSub(fn ($c) => $c->from('news_item_links')->join('news_items', 'news_items.id', '=', 'news_item_links.news_item_id')
                ->whereColumn('linkable_id', 'banks.id')->where('linkable_type', 'bank')->where('news_items.status', 'published')
                ->where('news_items.published_at', '>=', now()->subDays(30))->selectRaw('count(*)'), 'news_count')
            ->get()->where('news_count', '>', 0)->sortByDesc('news_count')->take(10)->values();
        $popular = $base()->with('source')->where('published_at', '>=', now()->subDays(7))->where('clicks', '>', 0)->orderByDesc('clicks')->limit(5)->get();
        $sources = NewsSource::query()->active()->where(fn ($w) => $w->whereNull('country_id')->orWhere('country_id', country()?->id))
            ->withCount(['items as published_count' => fn ($i) => $i->where('status', 'published')])->orderByDesc('published_count')->get()->where('published_count', '>', 0);
        $today = $base()->where('published_at', '>=', now()->startOfDay())->count();

        return view('news.index', compact('items', 'category', 'theme', 'bank', 'types', 'themes', 'banks', 'top', 'days', 'popular', 'sources', 'today'));
    }

    public function go(NewsItem $item): RedirectResponse
    {
        abort_unless($item->status === 'published', 404);
        NewsItem::query()->whereKey($item->id)->increment('clicks');

        return redirect()->away($item->url)->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'origin');
    }
}
