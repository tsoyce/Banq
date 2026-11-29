{{-- A102 · Новости рынка: лента заголовков из источников страны (регулятор, банки, СМИ) со ссылками на оригиналы.
     A234 · Новая вёрстка: шапка с рубриками, «Главное» (ведущая новость и три следом), лента по дням с временем,
     справа — банки в новостях, что читают, источники. --}}
@php($T = \App\Services\News\NewsTriage::class)
@extends('layouts.app', ['title' => 'Новости рынка'.($bank ? ' · '.$bank->displayName() : '').($theme ? ' · '.$T::THEMES[$theme] : '').' '.(country()?->genitive() ? '— банки '.country()->genitive() : ''),
    'description' => 'Свежие новости банков и финансового рынка'.(country()?->genitive() ? ' '.country()->genitive() : '').': регулятор, банки, ставки, курсы — заголовки и ссылки на первоисточники.'])

@section('content')
<div class="grid grid-cols-[minmax(0,1fr)] xl:grid-cols-[minmax(0,1fr)_320px] gap-5">
<div class="space-y-5 min-w-0">
    <section class="card p-6 md:p-8 overflow-hidden relative blog-hero" data-reveal>
        <div class="blog-hero-orb" aria-hidden="true"></div>
        <nav class="text-sm muted flex items-center gap-2 relative mb-5"><a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span><a href="{{ route('blog.index') }}" class="hover:text-[var(--text)]">Журнал</a><span class="faint">/</span><span>Новости рынка</span></nav>
        <div class="relative flex items-end justify-between gap-5">
            <h1 class="font-display font-bold blog-title min-w-0">Новости <span class="text-grad">рынка</span>@if ($bank)<span class="muted font-semibold block text-[0.5em] mt-2">{{ $bank->displayName() }}</span>@endif</h1>
            @if ($today)
                <div class="shrink-0 text-right">
                    <p class="num-hero text-[3.25rem] sm:text-[4.5rem] tabular"><span x-data x-count="{{ $today }}">{{ $today }}</span></p>
                    <p class="text-sm muted -mt-1 inline-flex items-center gap-1.5"><i class="mn-live" aria-hidden="true"></i>{{ plural($today, 'новость', 'новости', 'новостей') }} сегодня</p>
                </div>
            @endif
        </div>
        @if ($themes->sum() > 0)
            <div class="mn-themes relative mt-6" role="navigation" aria-label="Рубрики">
                <a href="{{ route('news.index', array_filter(['bank' => $bank?->slug, 'type' => $category])) }}" class="pill {{ $theme ? '' : 'is-active' }}">Все</a>
                @foreach ($T::THEMES as $k => $l)
                    @continue(! ($themes[$k] ?? 0))
                    <a href="{{ route('news.index', array_filter(['theme' => $k, 'bank' => $bank?->slug, 'type' => $category])) }}" class="pill {{ $theme === $k ? 'is-active' : '' }}" data-theme-key="{{ $k }}">@include('partials.icon', ['i' => $T::THEME_ICONS[$k], 'c' => 'w-4 h-4']) {{ $l }} <span class="faint tabular">{{ $themes[$k] }}</span></a>
                @endforeach
            </div>
        @endif
        @if ($types->count() > 1 || $bank || $category)
            <div class="relative mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm muted">
                <span class="faint">Источник:</span>
                <a href="{{ route('news.index', array_filter(['theme' => $theme, 'bank' => $bank?->slug])) }}" class="{{ $category ? 'hover:text-[var(--text)]' : 'text-[var(--text)] font-semibold' }}">все</a>
                @foreach (\App\Models\NewsSource::CATEGORIES as $k => $l)
                    @continue(! ($types[$k] ?? 0))
                    <a href="{{ route('news.index', array_filter(['type' => $k, 'theme' => $theme, 'bank' => $bank?->slug])) }}" class="{{ $category === $k ? 'text-[var(--text)] font-semibold' : 'hover:text-[var(--text)]' }}">{{ mb_strtolower($l) }}</a>
                @endforeach
                @if ($bank)<a href="{{ route('news.index', array_filter(['theme' => $theme, 'type' => $category])) }}" class="chip">✕ {{ $bank->displayName() }}</a>@endif
            </div>
        @endif
    </section>

    @if ($items->isEmpty())
        <section class="card py-14 text-center space-y-2" data-reveal>
            <p class="font-display font-semibold text-xl">Новостей пока нет</p>
            @if ($theme || $bank || $category)<a class="underline underline-offset-4 muted" href="{{ route('news.index') }}">Все новости рынка</a>
            @else<a class="underline underline-offset-4 muted" href="{{ route('blog.index') }}">Журнал</a>@endif
        </section>
    @else
        @if ($top->isNotEmpty())
            <section class="mn-top" data-reveal aria-label="Главное">
                @include('news._top', ['n' => $top->first(), 'lead' => true])
                <div class="mn-top-side">
                    @foreach ($top->slice(1) as $n)@include('news._top', ['n' => $n, 'lead' => false])@endforeach
                </div>
            </section>
        @endif

        @if ($days->isNotEmpty())
        <section class="card w-card" data-reveal>
            @foreach ($days as $day => $list)
                @php($d = \Illuminate\Support\Carbon::parse($day))
                <h2 class="mn-day"><span>{{ $d->isToday() ? 'Сегодня' : ($d->isYesterday() ? 'Вчера' : $d->translatedFormat($d->isCurrentYear() ? 'j F' : 'j F Y')) }}</span>
                    <span class="faint text-sm font-medium">{{ $d->translatedFormat('l') }}</span></h2>
                <ol class="mn-list">
                    @foreach ($list as $n)@include('news._item', ['n' => $n])@endforeach
                </ol>
            @endforeach
        </section>
        @endif
        {{ $items->links() }}
    @endif
</div>

<aside class="space-y-5 min-w-0" aria-label="Колонка справа">
    @if ($banks->isNotEmpty())
        <section class="card p-6" data-reveal>
            <h2 class="font-display font-bold text-xl mb-3">Банки в новостях</h2>
            <ol class="mn-banks">
                @foreach ($banks as $b)
                    <li><a href="{{ route('news.index', array_filter(['bank' => $b->slug, 'theme' => $theme])) }}" class="mn-bank-row {{ $bank?->id === $b->id ? 'is-active' : '' }}">
                        <span class="bank-mark !w-9 !h-9 !text-[0.6rem]" style="--c: {{ $b->brand_color ?? 'var(--brand-1)' }}">{{ $b->mark() }}</span>
                        <span class="min-w-0 truncate font-semibold">{{ $b->displayName() }}</span>
                        <span class="mn-bar" style="--w: {{ round(100 * $b->news_count / max(1, $banks->max('news_count'))) }}%"><span class="tabular">{{ $b->news_count }}</span></span>
                    </a></li>
                @endforeach
            </ol>
            <p class="faint text-xs mt-3">за 30 дней</p>
        </section>
    @endif

    @if ($popular->isNotEmpty())
        <section class="card p-6" data-reveal>
            <h2 class="font-display font-bold text-xl mb-3">Читают</h2>
            <ol class="grid">
                @foreach ($popular as $i => $n)
                    <li class="popular-row">
                        <span class="popular-n tabular">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>
                        <div class="min-w-0">
                            <a href="{{ $n->goUrl() }}" target="_blank" rel="noopener nofollow" class="font-semibold leading-snug hover:underline underline-offset-4 line-clamp-3">{{ $n->title }}</a>
                            <p class="text-xs muted mt-1">{{ $n->sourceName() }} · {{ $n->published_at?->diffForHumans() }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($sources->isNotEmpty())
        <section class="card p-6" data-reveal>
            <h2 class="font-display font-bold text-xl mb-3">Источники</h2>
            <ul class="grid gap-2.5 text-sm">
                @foreach ($sources as $s)
                    @php($host = preg_replace('/^www\./', '', (string) parse_url($s->site_url ?: $s->url, PHP_URL_HOST)))
                    <li class="flex items-center gap-2.5 min-w-0">
                        <span class="mnews-mark !w-7 !h-7 !rounded-lg !text-[0.7rem] shrink-0" aria-hidden="true" style="--h: {{ crc32($host) % 360 }}">{{ mb_strtoupper(mb_substr($s->name, 0, 1)) }}</span>
                        <span class="min-w-0 flex-1"><a href="{{ $s->site_url ?: $s->url }}" target="_blank" rel="noopener nofollow" class="font-semibold hover:underline underline-offset-4 truncate block">{{ $s->name }}</a>
                            <span class="faint text-xs">{{ \App\Models\NewsSource::CATEGORIES[$s->category] ?? '' }}</span></span>
                        <span class="faint tabular text-xs">{{ $s->published_count }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="faint text-xs mt-4">Заголовки и анонсы принадлежат источникам, полный текст — по ссылке. <a href="{{ route('bot') }}" class="underline">Убрать сайт из ленты</a></p>
        </section>
    @endif
</aside>
</div>
@endsection
