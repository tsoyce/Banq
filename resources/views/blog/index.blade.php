{{-- A37 · Лента блога: шапка-журнал с крупными цифрами, главный материал, сетка карточек
     («Показать ещё» без перезагрузки), справа — популярное, теги, RSS.
     A133 · Разделы (Новости, Обзоры, Аналитика…) — вкладками под шапкой; страница раздела /blog/{slug} — та же лента
     в цвете раздела, у «Новостей» — новости рынка справа.
     A177 · Одна ось навигации — разделы; рубрики WP открываются по старым адресам, но в интерфейсе не выводятся;
     теги — в шапке под поиском. --}}
@php
    $section ??= null;
    $sections ??= collect();
    $market ??= collect();
    $heading = $section ? ($category ? $section->name.' · '.$category->name : $section->name) : ($category?->name ?? ($tag ? '#'.$tag->name : 'Журнал'));
    $sub = $section ? ($section->tagline ?: $section->description ?: 'Материалы раздела «'.$section->name.'».') : ($category?->description ?? ($tag ? 'Публикации с тегом «'.$tag->name.'»' : 'Новости, обзоры банков и карт, аналитика и гайды.'));
    $here = $section ? $section->url() : ($category ? route('blog.category', $category) : ($tag ? route('blog.tag', $tag) : route('blog.index')));
    $count = $section ? ($category || $q !== '' ? $posts->total() + ($featured ? 1 : 0) : $sectionTotal) : ($category ? $categories->firstWhere('id', $category->id)?->posts_count ?? $posts->total() : ($tag ? $posts->total() : $total));
@endphp
@extends('layouts.app', ['title' => $section ? $heading.' · Журнал' : ($category ? $category->name.' · Журнал' : ($tag ? '#'.$tag->name.' · Журнал' : 'Журнал: новости, обзоры и аналитика банков')), 'description' => $section?->description ?: $sub])

@push('head')
    <link rel="alternate" type="application/rss+xml" title="{{ settings('site.name') }} — журнал" href="{{ route('blog.rss') }}">
@endpush

@php($fresh = $fresh->reject(fn ($p) => $p->id === $featured?->id)->values()->take(5))
@section('content')
<div class="grid grid-cols-[minmax(0,1fr)] xl:grid-cols-[minmax(0,1fr)_320px] gap-5">
    <div class="space-y-5 min-w-0">

        {{-- Шапка. A177 · без пояснительного текста: заголовок, «пульс» (свежие заголовки по кругу, прирост за неделю),
             поиск и темы-теги под ним — единственное место тегов на странице. --}}
        <section class="card p-6 md:p-8 overflow-hidden relative blog-hero" data-reveal @if ($section) data-section="{{ $section->slug }}" style="--c: {{ $section->colorOrDefault() }}" @endif>
            <div class="blog-hero-orb" aria-hidden="true"></div>
            @if ($section || $category || $tag)
            <nav class="text-sm muted flex items-center gap-2 relative mb-5"><a href="{{ route('blog.index') }}" class="hover:text-[var(--text)]">Журнал</a><span class="faint">/</span>
                @if ($section && $category)<a href="{{ $section->url() }}" class="hover:text-[var(--text)]">{{ $section->name }}</a><span class="faint">/</span><span>{{ $category->name }}</span>
                @elseif ($section)<span>{{ $section->name }}</span>
                @else<span>{{ $category?->name ?? 'Темы' }}</span>@endif
            </nav>
            @endif
            <div class="relative flex items-end justify-between gap-5">
                <div class="min-w-0">
                    <h1 class="font-display font-bold blog-title {{ $section ? 'flex items-center gap-4' : '' }}">
                        @if ($section)<span class="section-mark shrink-0" aria-hidden="true">@include('partials.icon', ['i' => $section->icon ?: 'news', 'c' => 'w-6 h-6'])</span><span>{{ $section->name }}@if ($category)<span class="muted font-semibold"> · {{ $category->name }}</span>@endif</span>
                        @elseif ($category || $tag){{ $heading }}@else<span class="text-grad">Журнал</span>@endif
                    </h1>
                    @if ($section?->tagline)<p class="muted mt-3 max-w-xl">{{ $section->tagline }}</p>@endif
                </div>
                <div class="shrink-0 text-right">
                    <p class="num-hero text-[3.25rem] sm:text-[5rem] tabular"><span x-data x-count="{{ $count }}">{{ $count }}</span></p>
                    <p class="text-sm muted -mt-1">{{ plural($count, 'публикация', 'публикации', 'публикаций') }}</p>
                    @if ($week && ! $category && ! $tag && $q === '')<p class="text-sm muted"><b class="text-grad tabular">+{{ $week }}</b> за неделю</p>@endif
                </div>
            </div>
            @if ($fresh->isNotEmpty() && ! $category && ! $tag)
                <div class="jpulse relative mt-5" x-data="fxPulse({{ $fresh->count() }}, 5)" @mouseenter="hold(true)" @mouseleave="hold(false)" @focusin="hold(true)" @focusout="hold(false)">
                    <span class="jpulse-tag"><i class="jpulse-dot" aria-hidden="true"></i>Свежее</span>
                    <ol class="jpulse-list" aria-live="off">
                        @foreach ($fresh as $i => $p)
                            <li :class="{ 'is-on': cur === {{ $i }} }" @class(['is-on' => $i === 0]) :aria-hidden="cur !== {{ $i }}">
                                <a href="{{ $p->url() }}" :tabindex="cur === {{ $i }} ? 0 : -1" class="jpulse-link"><span class="truncate">{{ $p->title }}</span><time class="jpulse-time tabular max-sm:hidden" datetime="{{ $p->published_at?->toIso8601String() }}">{{ $p->published_at?->isCurrentYear() ? $p->published_at->translatedFormat('j M') : $p->published_at?->translatedFormat('j M Y') }}</time></a>
                            </li>
                        @endforeach
                    </ol>
                    @if ($fresh->count() > 1)
                        <button type="button" class="jpulse-next" @click="step(1)" aria-label="Следующий заголовок">@include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</button>
                    @endif
                </div>
            @endif
            {{-- Поиск по журналу --}}
            <form action="{{ $here }}" method="get" class="relative mt-6 blog-search" role="search">
                @include('partials.icon', ['i' => 'search', 'c' => 'w-[18px] h-[18px] faint'])
                <input type="search" name="q" value="{{ $q }}" placeholder="{{ $section ? 'Поиск в разделе' : 'Поиск по журналу' }}" aria-label="Поиск по журналу" class="flex-1 min-w-0 bg-transparent outline-none py-3">
                @if ($section && $category)<input type="hidden" name="c" value="{{ $category->slug }}">@endif
                @if ($kind)<input type="hidden" name="kind" value="{{ $kind }}">@endif
                <button class="btn btn-primary !py-2">Найти</button>
            </form>
            {{-- A177 · Темы: популярные сразу, остальные — по кнопке --}}
            @php($topTags = 8)
            @if ($tags->isNotEmpty())
                <div class="jtags relative mt-4" x-data="{ all: false }">
                    @foreach ($tags as $n => $t)
                        <a href="{{ route('blog.tag', $t) }}" class="jtag {{ $tag?->id === $t->id ? 'is-active' : '' }}" @if ($n >= $topTags && $tag?->id !== $t->id) x-show="all" x-cloak @endif>#{{ $t->name }} <span class="tabular">{{ $t->posts_count }}</span></a>
                    @endforeach
                    @if ($tags->count() > $topTags)
                        <button type="button" class="jtag is-more" @click="all = !all" :aria-expanded="all"><span x-show="!all">Все темы · {{ $tags->count() }}</span><span x-show="all" x-cloak>Свернуть</span></button>
                    @endif
                </div>
            @endif
        </section>

        {{-- A133 · Разделы — единственный уровень навигации ленты (A177: рубрики WP из интерфейса убраны) --}}
        @include('blog._sections')

        @if ($q !== '')
            <p class="text-sm muted px-1">По запросу «<b class="text-[var(--text)]">{{ $q }}</b>» — {{ $posts->total() }} {{ plural($posts->total(), 'публикация', 'публикации', 'публикаций') }} · <a href="{{ url()->current() }}" class="underline underline-offset-4">сбросить</a></p>
        @endif

        {{-- Главный материал --}}
        @if ($featured)
            <article class="card featured-post overflow-hidden" data-reveal>
                <a href="{{ $featured->url() }}" class="featured-media" tabindex="-1" aria-hidden="true">@include('blog._cover', ['post' => $featured, 'eager' => true])</a>
                <div class="featured-glass">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="chip !bg-white/15 !text-white backdrop-blur">@include('partials.icon', ['i' => 'spark', 'c' => 'w-3.5 h-3.5']) Главное</span>
                        @include('blog._category', ['post' => $featured, 'c' => 'is-light'])
                    </div>
                    <h2 class="featured-title font-display font-bold"><a href="{{ $featured->url() }}" class="stretched">{{ $featured->title }}</a></h2>
                    @if ($featured->lead)<p class="featured-lead">{{ $featured->lead }}</p>@endif
                    <div class="flex items-center gap-3 text-sm">
                        @if ($featured->author)@include('partials.avatar', ['u' => $featured->author, 'c' => '!w-8 !h-8 text-xs'])<span class="font-semibold">{{ $featured->author->name }}</span>@endif
                        @include('blog._meta', ['post' => $featured, 'c' => 'opacity-80'])
                    </div>
                </div>
            </article>
        @endif

        {{-- Лента --}}
        @if ($posts->isEmpty() && ! $featured)
            <section class="card empty" data-reveal>
                <span class="icon-tile !w-16 !h-16 !rounded-2xl" style="background: var(--grad); color: #fff">@include('partials.icon', ['i' => $q !== '' ? 'search' : 'news', 'c' => 'w-7 h-7'])</span>
                <div>
                    <h2 class="font-display font-bold text-2xl">{{ $q !== '' ? 'Ничего не нашлось' : 'Первые материалы уже в работе' }}</h2>
                    <p class="muted mt-2 max-w-md mx-auto">{{ $q !== '' ? 'Попробуйте другое слово — например, название банка или продукта.' : 'Здесь будут новости рынка, разборы вкладов и карт, аналитика ставок и честные обзоры. Подпишитесь на RSS, чтобы не пропустить.' }}</p>
                </div>
                <div class="flex flex-wrap justify-center gap-2">
                    @if ($q !== '' || $category || $tag || $kind || $section)<a href="{{ route('blog.index') }}" class="btn btn-primary">Весь журнал</a>@endif
                    <a href="{{ route('deposits.index') }}" class="btn btn-ghost">@include('partials.icon', ['i' => 'piggy', 'c' => 'w-4 h-4']) Вклады</a>
                    <a href="{{ route('cards.index') }}" class="btn btn-ghost">@include('partials.icon', ['i' => 'card', 'c' => 'w-4 h-4']) Карты</a>
                </div>
            </section>
        @else
            <div x-data="loadMore('{{ $posts->nextPageUrl() }}')">
                <div class="post-grid" x-ref="grid">
                    @include('blog._grid', ['posts' => $posts])
                </div>
                @if ($posts->hasMorePages())
                    <div class="flex justify-center mt-6" x-show="next">
                        <a href="{{ $posts->nextPageUrl() }}" class="btn btn-ghost !px-6" @click.prevent="more()" :class="loading && 'is-loading'">
                            <span x-show="!loading">Показать ещё</span><span x-show="loading" x-cloak class="dot-loader" aria-label="Загрузка"><i></i><i></i><i></i></span>
                        </a>
                    </div>
                @endif
            </div>
        @endif
    </div>

    {{-- ===== Правая колонка ===== --}}
    <aside class="space-y-5 min-w-0" aria-label="Колонка справа">
        @if ($market->isNotEmpty()){{-- A133 · у «Новостей» — новости рынка из источников (A102) --}}
            <section class="card p-6" data-reveal>
                <div class="flex items-center justify-between gap-3 mb-3">
                    <h2 class="font-display font-bold text-xl">Новости рынка</h2>
                    <a href="{{ route('news.index') }}" class="text-sm muted hover:text-[var(--text)] inline-flex items-center gap-1">Вся лента @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>
                </div>
                <ol class="news-list mnews-list is-narrow">
                    @foreach ($market as $n)<li>@include('news._row', ['n' => $n, 'lead' => false, 'compact' => true])</li>@endforeach
                </ol>
            </section>
        @endif

        @if ($popular->isNotEmpty())
            <section class="card p-6" data-reveal>
                <h2 class="font-display font-bold text-xl mb-3">{{ $section ? 'Самое читаемое в разделе' : 'Читают сейчас' }}</h2>
                <ol class="grid">
                    @foreach ($popular as $n => $p)
                        <li class="popular-row">
                            <span class="popular-n tabular">{{ str_pad((string) ($n + 1), 2, '0', STR_PAD_LEFT) }}</span>
                            <div class="min-w-0">
                                <a href="{{ $p->url() }}" class="font-semibold leading-snug hover:underline underline-offset-4 line-clamp-2">{{ $p->title }}</a>
                                <p class="text-xs muted mt-1 flex items-center gap-1">@if ($p->publicViews())@include('partials.icon', ['i' => 'eye', 'c' => 'w-3.5 h-3.5']){{ number_format($p->publicViews(), 0, ',', ' ') }} · @endif{{ ($p->section?->is_active ? $p->section->name : null) ?? $p->category?->name ?? $p->kindLabel() }} · {{ $p->reading_minutes }} мин</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        {{-- A178 · колонка из виджетов (админка → Контент → Виджеты → «Журнал · правая колонка»); в разделе «Актуальное» не дублирует самое читаемое раздела --}}
        @foreach (app(\App\Widgets\WidgetRegistry::class)->for('blog_aside') as $w)
            @continue($section && $w['type'] === 'trending')
            @include('widgets._item', ['w' => $w, 'area' => 'aside'])
        @endforeach

        <section class="card card-ink p-6 space-y-4 overflow-hidden relative" data-reveal style="--d:.1s">
            <span class="icon-tile !bg-white/10 !text-white">@include('partials.icon', ['i' => 'rss', 'c' => 'w-5 h-5'])</span>
            <div>
                <h2 class="font-display font-bold text-xl">Читайте в своём ридере</h2>
            </div>
            <div class="flex gap-2" x-data="copyText('{{ route('blog.rss') }}')">
                <a href="{{ route('blog.rss') }}" class="btn !bg-white !text-black !py-2 text-sm">Открыть RSS</a>
                <button type="button" class="btn !bg-white/10 !text-white !py-2 text-sm" @click="copy()">
                    <span x-show="!done" class="inline-flex items-center gap-1.5">@include('partials.icon', ['i' => 'copy', 'c' => 'w-4 h-4']) Ссылка</span>
                    <span x-show="done" x-cloak class="inline-flex items-center gap-1.5">@include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4']) Скопировано</span>
                </button>
            </div>
        </section>

    </aside>
</div>
@endsection
