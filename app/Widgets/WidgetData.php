<?php

namespace App\Widgets;

use App\Enums\RatingKind;
use App\Models\Bank;
use App\Models\NewsItem;
use App\Models\PaymentSystem;
use App\Models\Post;
use App\Models\PostSection;
use App\Models\Review;
use App\Models\ServicePackage;
use App\Models\Tag;
use App\Services\Cards\CardCatalog;
use App\Services\Currency\CurrencyRates;
use App\Services\Loans\LoanCatalog;
use App\Services\Macro\MacroIndicators;
use App\Services\News\NewsCollector;
use App\Services\Ratings\RatingBoard;
use App\Services\Reviews\ReviewTargets;
use App\Support\Blog\HtmlSanitizer;
use App\Support\Market;
use Illuminate\Support\Collection;

/**
 * A61 · Данные виджетов главной. Один экземпляр на запрос (scoped): публикации, уже показанные выше
 * (Hero-слайдер), не повторяются в ленте ниже. Метод на каждый вид — WidgetData::for($widget).
 */
class WidgetData
{
    /** id публикаций, уже стоящих на странице */
    private array $shown = [];

    private array $memo = [];

    public function __construct(private Market $market) {}

    public function for(array $w): array
    {
        $method = 'type'.str_replace('_', '', ucwords($w['type'], '_'));

        return method_exists($this, $method) ? $this->{$method}($w['settings'] ?? []) : [];
    }

    private function remember(string $key, \Closure $fn): mixed
    {
        return $this->memo[$key] ??= $fn();
    }

    /** Публикации ленты, ещё не показанные на странице. */
    private function posts(int $limit, ?\Closure $scope = null): Collection
    {
        $q = Post::query()->feed()->whereNotIn('id', $this->shown);
        if ($scope) {
            $scope($q);
        }
        $posts = $q->limit($limit)->get();
        array_push($this->shown, ...$posts->pluck('id')->all());

        return $posts;
    }

    private function typeHero(array $s): array
    {
        $n = max(1, min(8, (int) ($s['count'] ?? 5)));
        $source = $s['source'] ?? 'mixed';
        $featured = $source === 'latest' ? collect() : Post::query()->feed()->where('is_featured', true)->limit($n)->get();
        array_push($this->shown, ...$featured->pluck('id')->all());
        $rest = $source === 'featured' ? collect() : $this->posts($n - $featured->count());

        return ['slides' => $featured->concat($rest)->values(), 'byTerm' => ($s['side'] ?? 'rate') === 'rate' ? $this->byTerm() : []];
    }

    private function typeNews(array $s): array
    {
        $kind = $s['kind'] ?? '';
        $section = PostSection::findCached($s['section'] ?? null); // A135

        return ['section' => $section, 'posts' => $this->posts(max(1, min(20, (int) ($s['count'] ?? 8))), fn ($q) => $q->when($kind, fn ($x) => $x->where('kind', $kind))
            ->when($section, fn ($x) => $x->where('section_id', $section->id)))];
    }

    /** A102 · Новости рынка из внешних источников (пустой список — виджет не показывается). */
    private function typeMarketNews(array $s): array
    {
        app(NewsCollector::class)->ensureFresh();
        $cat = $s['category'] ?? '';

        return ['items' => NewsItem::query()->feed()->with('banks')
            ->when($cat, fn ($q) => $q->whereHas('source', fn ($x) => $x->where('category', $cat)))
            ->limit(max(1, min(20, (int) ($s['count'] ?? 8))))->get()];
    }

    private function typeTrending(array $s): array
    {
        $days = max(1, (int) ($s['days'] ?? 30));
        $n = max(1, min(10, (int) ($s['count'] ?? 5)));
        // самое читаемое — без исключения показанных выше: «актуальное» может совпадать с главным
        $posts = Post::query()->feed()->where('published_at', '>=', now()->subDays($days))->reorder()->orderByDesc('views')->orderByDesc('published_at')->limit($n)->get();
        if ($posts->count() < $n) { // молодой журнал: добираем самым читаемым за всё время
            $posts = $posts->concat(Post::query()->feed()->whereNotIn('id', $posts->pluck('id'))->reorder()->orderByDesc('views')->limit($n - $posts->count())->get());
        }

        return ['posts' => $posts];
    }

    private function typeJournal(array $s): array
    {
        $cat = $s['category'] ?? '';
        $section = PostSection::findCached($s['section'] ?? null); // A135

        return ['tabs' => ($s['tabs'] ?? false) && ! $section && ! $cat ? $this->sectionTabs() : collect(), // A617
            'section' => $section, 'posts' => $this->posts(max(1, min(12, (int) ($s['count'] ?? 6))), fn ($q) => $q->when($cat, fn ($x) => $x->where('category_id', (int) $cat))
            ->when($section, fn ($x) => $x->where('section_id', $section->id)))];
    }

    /** A617 · Разделы журнала переключателем над сеткой: число публикаций и по три свежие в каждом (одним запросом). */
    private function sectionTabs(int $each = 3): Collection
    {
        $sections = PostSection::cached();
        $counts = $sections->isEmpty() ? collect() : Post::query()->published()->forCountry()->whereNotNull('section_id')
            ->selectRaw('section_id, count(*) as n')->groupBy('section_id')->pluck('n', 'section_id');
        $sections = $sections->filter(fn ($sec) => ($counts[$sec->id] ?? 0) > 0);
        if ($sections->count() < 2) {
            return collect();
        }
        $ranked = Post::query()->published()->forCountry()->whereIn('section_id', $sections->pluck('id'))->select(['id'])
            ->selectRaw('row_number() over (partition by section_id order by published_at desc, id desc) as rn');
        $posts = Post::query()->feed()->whereIn('id', \Illuminate\Support\Facades\DB::query()->fromSub($ranked, 'r')->where('rn', '<=', $each)->select('id'))->get()->groupBy('section_id');

        return $sections->map(fn ($sec) => ['section' => $sec, 'count' => (int) $counts[$sec->id], 'posts' => $posts->get($sec->id, collect())->values()])->values();
    }

    /** A135 · Разделы журнала: число публикаций и свежие заголовки (уже показанные выше не исключаются — это навигация). */
    private function typeJournalSections(array $s): array
    {
        $n = max(0, min(4, (int) ($s['headlines'] ?? 2)));
        $sections = PostSection::cached();
        if ($sections->isEmpty()) {
            return ['sections' => collect()];
        }
        $counts = Post::query()->published()->forCountry()->whereNotNull('section_id')
            ->selectRaw('section_id, count(*) as n')->groupBy('section_id')->pluck('n', 'section_id');

        $sections = $sections->filter(fn ($sec) => ($counts[$sec->id] ?? 0) > 0);
        // A558 · свежие заголовки всех разделов — одним запросом (номер строки внутри раздела), а не запросом на раздел
        $heads = collect();
        if ($n && $sections->isNotEmpty()) {
            $ranked = Post::query()->published()->forCountry()->whereIn('section_id', $sections->pluck('id'))
                ->select(['id', 'slug', 'title', 'published_at', 'type', 'section_id'])
                ->selectRaw('row_number() over (partition by section_id order by published_at desc, id desc) as rn');
            $heads = Post::query()->withoutGlobalScopes()->fromSub($ranked, 'posts')->where('rn', '<=', $n) // условия видимости — внутри
                ->orderByDesc('published_at')->orderByDesc('id')->get()->groupBy('section_id');
        }

        return ['sections' => $sections->map(fn ($sec) => [
            'section' => $sec, 'count' => (int) $counts[$sec->id],
            'posts' => $heads->get($sec->id, collect())->values(),
        ])->values()];
    }

    private function typeTags(array $s): array
    {
        return ['tags' => Tag::query()->whereHas('posts', fn ($q) => $q->published()->forCountry())
            ->withCount(['posts' => fn ($q) => $q->published()->forCountry()])->orderByDesc('posts_count')->orderBy('name')
            ->limit(max(1, min(30, (int) ($s['count'] ?? 12))))->get()];
    }

    private function typePulse(array $s): array
    {
        return $this->remember('pulse.'.($s['second'] ?? 'macro'), function () use ($s) {
            $rates = $this->market->rates();
            $best = $rates->first();
            $fx = $this->fx();
            $cards = app(CardCatalog::class)->all();
            // A160 · карточка курса листает все валюты табло (порядок — как в админке «Курсы валют»), USD — первым
            $fxItems = collect($fx['items'] ?? [])->sortBy(fn ($i) => $i['code'] === 'USD' ? 0 : 1)->values()->all();
            $usd = $fxItems[0] ?? null;

            // A313 · вторая плитка — ставка и инфляция (курс дублирует ленту и карточку); нет данных — курс
            $second = array_key_exists($s['second'] ?? 'macro', WidgetRegistry::PULSE_SECOND) ? ($s['second'] ?? 'macro') : 'macro';
            $macro = in_array($second, ['macro', 'key_rate', 'inflation'], true) ? $this->macro() : null;
            $macroItems = $macro ? array_values(array_intersect_key($macro['items'], array_flip($second === 'macro' ? ['key_rate', 'inflation'] : [$second]))) : [];
            if (in_array($second, ['macro', 'key_rate', 'inflation'], true) && ! $macroItems) {
                $second = 'fx';
            }

            return [
                'best' => $best, 'second' => $second, 'macro' => $macro, 'macroItems' => $macroItems,
                'fx' => $fx, 'fxItem' => $second === 'fx' ? $usd : null, 'fxItems' => $fxItems,
                'banks' => Bank::query()->active()->inCountry()->count(),
                'products' => $this->market->allRates()->pluck('deposit_product_id')->unique()->count() + $cards->count() + ServicePackage::query()->active()->inCountry()->count()
                    + app(LoanCatalog::class)->all()->count(), // A84: + кредиты
                'cards' => $cards->count(),
                'cashback' => $cards->max(fn ($c) => (float) $c->cashback_max) ?: null,
                'reviews' => Review::query()->approved()->inCountry()->count(),
                'updated' => $rates->max('updated_at'),
            ];
        });
    }

    private function typeDeposits(array $s): array
    {
        $top = $this->market->top(max(1, min(12, (int) ($s['count'] ?? 6))));

        return ['top' => $top, 'best' => $this->market->rates()->first(), 'byTerm' => $this->byTerm(), 'count' => max(1, min(12, (int) ($s['count'] ?? 6)))];
    }

    /** A616 · Лучшие ставки по срокам — общие для «Лучшей ставки» рядом со слайдером и блока вкладов. */
    private function byTerm(): array
    {
        return $this->remember('byTerm', fn () => $this->market->byTerm(12));
    }

    private function typeProducts(array $s): array
    {
        $cards = app(CardCatalog::class)->all();

        // A531–A532 · живые плитки: лучшие карты по кэшбэку (стопка), знаки систем, самый дешёвый пакет, топ ставок вкладов.
        // Всё — из уже загруженных списков или одним запросом вместо прежнего count(): бюджет SQL главной не растёт.
        $systems = PaymentSystem::query()->active()->ordered()->get();
        $packages = ServicePackage::query()->active()->inCountry()->with('bank.country')->get();
        $cheapest = $packages->filter(fn ($p) => $p->yearlyFee() !== null)->sortBy(fn ($p) => $p->yearlyFee())->first();

        return [
            'cards' => $cards->count(),
            'cashback' => $cards->max(fn ($c) => (float) $c->cashback_max) ?: null,
            'topCards' => $cards->filter(fn ($c) => (float) $c->cashback_max > 0)->sortByDesc(fn ($c) => (float) $c->cashback_max)->take(3)->values(),
            'systems' => $systems->count(),
            'systemList' => $systems->take(5),
            'packages' => $packages->count(),
            'cheapest' => $cheapest,
            'rates' => $this->market->top(6)->map(fn ($r) => (float) $r->rate)->values()->all(),
            'loans' => app(LoanCatalog::class)->all()->count(), // A84
            'loanRate' => app(LoanCatalog::class)->stats()['best']?->baseRate(),
            'deposits' => $this->market->rates()->pluck('deposit_product_id')->unique()->count(),
            'banks' => Bank::query()->active()->inCountry()->count(),
            'leader' => app(RatingBoard::class)->top(RatingKind::Objective, 1)->first(), // A617 · плитка «Рейтинги»
        ];
    }

    /** A262 · «От автора»: основатель, его свежие материалы (кроме новостей) и авторский рейтинг банков. */
    private function typeAuthor(array $s): array
    {
        $user = app(\App\Support\Founder::class)->user();
        if (! $user) {
            return [];
        }
        $n = max(0, min(6, (int) ($s['count'] ?? 3))); // A617 · 0 — без списка статей
        $mine = fn ($q) => $q->where('author_id', $user->id)->where('kind', '!=', 'news');
        $posts = $n ? $this->posts($n, $mine) : collect();
        if ($n && $posts->isEmpty()) { // всё авторское уже в Hero — повторяем, чем оставить главную без автора
            $posts = $mine(Post::query()->feed())->limit($n)->get();
        }

        return [
            'user' => $user, 'posts' => $posts,
            'total' => Post::query()->published()->forCountry()->where('author_id', $user->id)->count(),
            'top' => ($s['rating'] ?? true) ? app(RatingBoard::class)->top(RatingKind::Author, 3) : collect(),
        ];
    }

    private function typeRatings(array $s): array
    {
        $board = app(RatingBoard::class);
        $kind = $board->top(RatingKind::People, 1)->isNotEmpty() ? RatingKind::People : RatingKind::Objective;

        // A530 · по виду — топ-5 для вкладок баннера (только виды, где есть оценки); всё из одного расчёта табло
        $boards = collect(RatingKind::cases())->mapWithKeys(fn ($k) => [$k->value => $board->top($k, 5)])->filter(fn ($l) => $l->isNotEmpty());

        return [
            'kind' => $kind, 'top' => $board->top($kind, 3), 'boards' => $boards,
            'reviews' => Review::query()->approved()->inCountry()->count(), // A90 · отзывы любых предметов страны
        ];
    }

    /** A90 · Свежие отзывы страны: все или об одном виде предметов. */
    private function typeReviews(array $s): array
    {
        $about = ReviewTargets::has($s['about'] ?? null) ? $s['about'] : null;

        return ['reviews' => Review::query()->approved()->inCountry()->with(['user', 'bank', 'reviewable'])
            ->when($about, fn ($q) => $q->where('reviewable_type', $about))
            ->latest('published_at')->latest('id')->take(max(1, min(12, (int) ($s['count'] ?? 4))))->get()];
    }

    private function typeFx(array $s): array
    {
        return ['fx' => $this->fx()];
    }

    /** A314 · Ставка и инфляция страны. */
    private function typeMacro(array $s): array
    {
        return ['macro' => $this->macro()];
    }

    private function macro(): array
    {
        return $this->remember('macro', function () {
            $m = app(MacroIndicators::class);
            $m->ensureFresh(country());

            return $m->board(country()) + ['country' => country()];
        });
    }

    private function typeCalc(array $s): array
    {
        return ['rate' => (float) ($this->market->rates()->first()?->rate ?? 15)];
    }

    private function typeHtml(array $s): array
    {
        return ['html' => app(HtmlSanitizer::class)->clean((string) ($s['html'] ?? ''))];
    }

    private function fx(): ?array
    {
        return $this->remember('fx', function () {
            if (! settings('fx.home_card', true)) {
                return null;
            }
            $rates = app(CurrencyRates::class);
            $rates->ensureFresh(country());

            return $rates->board(country());
        });
    }
}
