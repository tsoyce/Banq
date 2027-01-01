{{-- A37 · Публикация: прогресс чтения, шапка с крупным заголовком, обложка, текст с живыми вставками продуктов,
     справа — оглавление, реакции и «поделиться»; ниже — о ком материал, теги, комментарии, похожие. --}}
@extends('layouts.app', ['title' => $post->metaTitle(), 'description' => $post->metaDescription()])

@if ($post->coverUrl())@section('og-image', '1')@endif {{-- A56 --}}
@push('head')
    <link rel="canonical" href="{{ $post->url() }}">
    <meta property="og:type" content="article">
    <meta property="og:url" content="{{ $post->url() }}">
    @if ($post->coverUrl())<meta property="og:image" content="{{ url($post->coverUrl()) }}"><meta name="twitter:card" content="summary_large_image">@endif
    @if ($post->published_at)<meta property="article:published_time" content="{{ $post->published_at->toIso8601String() }}">@endif
    @unless ($post->isPublished())<meta name="robots" content="noindex">@endunless
    <link rel="alternate" type="application/rss+xml" title="{{ settings('site.name') }} — журнал" href="{{ route('blog.rss') }}">
    <script type="application/ld+json">{!! json_encode(array_filter([
        '@@context' => 'https://schema.org', '@type' => $post->kind === 'news' ? 'NewsArticle' : 'Article',
        'headline' => $post->title, 'description' => $post->metaDescription(), 'image' => $post->coverUrl() ? [url($post->coverUrl())] : null,
        'datePublished' => $post->published_at?->toIso8601String(), 'dateModified' => $post->updated_at?->toIso8601String(),
        'author' => $post->author ? ['@type' => 'Person', 'name' => $post->author->name] : null,
        'publisher' => ['@type' => 'Organization', 'name' => settings('site.name')], 'mainEntityOfPage' => $post->url(),
    ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
{{-- Прогресс чтения --}}
<div class="read-progress" x-data="readProgress" :style="'--p:' + p" aria-hidden="true"></div>

@unless ($post->isPublished())
    <div class="card px-5 py-3 mb-5 flex flex-wrap items-center gap-3 text-sm" style="background: color-mix(in oklab, var(--warn) 14%, var(--card))">
        @include('partials.icon', ['i' => 'lock', 'c' => 'w-4 h-4']) <b>{{ $post->stateLabel() }}</b>
        <span class="muted">{{ $post->isScheduled() ? 'Выйдет '.$post->published_at->translatedFormat('j F в H:i').'. ' : '' }}Видно только сотрудникам.</span>
        <a href="{{ route('admin.resource.edit', ['posts', $post->id]) }}" class="btn btn-primary !py-1.5 text-sm ml-auto">@include('partials.icon', ['i' => 'pen', 'c' => 'w-4 h-4']) В редактор</a>
    </div>
@endunless

{{-- A59 · ширина текста: материал задаёт (или «авто» по таблицам), читатель может переключить --}}
<div class="post-wrap grid grid-cols-[minmax(0,1fr)] xl:grid-cols-[minmax(0,1fr)_300px] gap-5 items-start" data-width="{{ $layout = $post->resolvedLayout($html) }}" data-default="{{ $layout }}">
<script>(function (w) { try { var v = localStorage.getItem('banq.read'); if (v) w.dataset.width = v; } catch (e) {} document.documentElement.dataset.read = w.dataset.width; })(document.currentScript.parentElement);</script>
    <article class="min-w-0 space-y-5">
        <div class="card post-sheet" data-reveal>
            <header class="post-head">
                @include('blog._width'){{-- A59 --}}
                <nav class="text-sm muted flex items-center gap-2 flex-wrap"><a href="{{ route('blog.index') }}" class="hover:text-[var(--text)]">Журнал</a>
                    @if ($post->section?->is_active)<span class="faint">/</span><a href="{{ $post->section->url() }}" class="hover:text-[var(--text)]">{{ $post->section->name }}</a>@endif{{-- A133 --}}
                    @if ($post->category && ! $post->section?->is_active)<span class="faint">/</span><a href="{{ route('blog.category', $post->category) }}" class="hover:text-[var(--text)]">{{ $post->category->name }}</a>@endif{{-- A177 · рубрика WP — только без раздела --}}
                </nav>
                <div class="flex items-center gap-2 flex-wrap mt-6">
                    @if ($post->section?->is_active)<a href="{{ $post->section->url() }}" class="chip !py-0.5 !text-[0.72rem] font-semibold" style="color: {{ $post->section->colorOrDefault() }}">@include('partials.icon', ['i' => $post->section->icon ?: 'news', 'c' => 'w-3.5 h-3.5']) {{ $post->section->name }}</a>@endif
                    @unless ($post->section?->is_active)@include('blog._category', ['post' => $post])@endunless
                    @if ($post->kind !== 'article' && $post->kind !== $post->section?->kind && mb_substr($post->kindLabel(), 0, 4) !== mb_substr(($post->section?->is_active ? $post->section->name : $post->category?->name) ?? '', 0, 4))<span class="chip !py-0.5 !text-[0.72rem]">{{ $post->kindLabel() }}</span>@endif
                    @if ($post->country)<span class="chip !py-0.5 !text-[0.72rem]">{!! $post->country->flagImg() !!} {{ $post->country->name }}</span>@endif
                </div>
                <h1 class="post-title font-display font-bold">{{ $post->title }}</h1>
                @if ($post->lead)<p class="post-lead">{{ $post->lead }}</p>@endif
                <div class="post-byline">
                    @if ($post->author)
                        @php($authorUrl = app(\App\Support\Founder::class)->urlFor($post->author)) {{-- A55 · основатель → /author --}}
                        <a @if ($authorUrl) href="{{ $authorUrl }}" @endif class="flex items-center gap-3 min-w-0">
                            @include('partials.avatar', ['u' => $post->author, 'c' => '!w-11 !h-11'])
                            <span class="min-w-0"><b class="block truncate">{{ $post->author->name }}</b><span class="text-xs muted">{{ app(\App\Support\Founder::class)->is($post->author) ? settings('author.headline', 'Автор') : (['admin' => 'Главный редактор', 'editor' => 'Редактор'][$post->author->role] ?? 'Автор') }}</span></span>
                        </a>
                    @endif
                    <div class="post-byline-facts">
                        @if ($post->published_at)<span><span class="cell-label">Дата</span><time datetime="{{ $post->published_at->toIso8601String() }}">{{ $post->published_at->translatedFormat('j F Y') }}</time></span>@endif
                        <span><span class="cell-label">Чтение</span>{{ $post->reading_minutes }} мин</span>
                        @if ($post->publicViews())<span><span class="cell-label">Просмотры</span><span class="tabular">{{ number_format($post->publicViews(), 0, ',', ' ') }}</span></span>@endif
                    </div>
                </div>
            </header>

            @if ($post->coverUrl())
                <figure class="post-hero-cover" data-lightbox>
                    @include('blog._cover', ['post' => $post, 'eager' => true])
                    @if ($post->cover_caption)<figcaption>{{ $post->cover_caption }}</figcaption>@endif
                </figure>
            @endif

            @unless ($post->coverUrl()){{-- A620 · без картинки — рисунок по теме --}}
                <div class="post-hero-cover post-hero-art" aria-hidden="true">@include('blog._cover', ['post' => $post, 'lineStep' => 13])</div>
            @endunless

            {{-- Оглавление для телефона/планшета --}}
            @if (count($toc) > 2)
                <details class="toc-inline">
                    <summary>@include('partials.icon', ['i' => 'list', 'c' => 'w-4 h-4']) Содержание <span class="faint tabular">{{ count($toc) }}</span></summary>
                    <ol>@foreach ($toc as $h)<li class="lvl-{{ $h['level'] }}"><a href="#{{ $h['id'] }}">{{ $h['text'] }}</a></li>@endforeach</ol>
                </details>
            @endif

            <div class="prose-banq" id="post-body" data-lightbox>{!! app(\App\Services\Ads\AdServer::class)->inject($html, 'article-inline') !!}</div>{{-- A51 · место внутри статьи; A52 · лайтбокс --}}

            @if ($post->source_url || $post->source_name)
                <p class="post-source">Источник: @if ($post->source_url)<a href="{{ $post->source_url }}" target="_blank" rel="noopener nofollow">{{ $post->source_name ?: parse_url($post->source_url, PHP_URL_HOST) }}</a>@else{{ $post->source_name }}@endif</p>
            @endif

            @if ($post->tags->isNotEmpty())
                <div class="post-tags">
                    @foreach ($post->tags as $t)<a href="{{ route('blog.tag', $t) }}" class="btn btn-ghost !py-1.5 !px-3 text-sm !font-medium">#{{ $t->name }}</a>@endforeach
                </div>
            @endif

            {{-- Реакции + поделиться (внизу статьи — на всех экранах) --}}
            <div class="post-actions">
                @include('blog._reactions')
                @include('blog._share')
            </div>
        </div>

        {{-- О ком материал: банки, вклады, карты, пакеты, платёжные системы, уровни --}}
        @if ($linked)
            @include('blog._linked')
        @endif

        {{-- Комментарии --}}
        @include('blog._comments')

        {{-- Дальше по журналу --}}
        @if ($prev || $next)
            <nav class="grid sm:grid-cols-2 gap-5" aria-label="Соседние публикации">
                @if ($prev)<a href="{{ route('blog.show', $prev) }}" class="card lift p-5 group"><span class="kicker">← раньше</span><p class="font-semibold mt-2 line-clamp-2 group-hover:underline underline-offset-4">{{ $prev->title }}</p></a>@else<span></span>@endif
                @if ($next)<a href="{{ route('blog.show', $next) }}" class="card lift p-5 text-right group"><span class="kicker">позже →</span><p class="font-semibold mt-2 line-clamp-2 group-hover:underline underline-offset-4">{{ $next->title }}</p></a>@endif
            </nav>
        @endif

        @if ($related->isNotEmpty())
            <section class="space-y-4">
                <h2 class="font-display font-bold text-2xl px-1">Читайте также</h2>
                <div class="post-grid is-3">
                    @foreach ($related as $i => $r)@include('blog._card', ['post' => $r, 'i' => $i])@endforeach
                </div>
            </section>
        @endif
    </article>

    {{-- ===== Правая колонка: оглавление (со скролл-шпионом), реакции, поделиться ===== --}}
    <aside class="post-rail hidden xl:block sticky top-[88px] space-y-5">
        @if (count($toc) > 1)
            <nav class="card p-5" x-data="tocSpy" aria-label="Содержание">
                @if (collect($toc)->where('level', 2)->count() > 1){{-- A620 · рисунок меняется вслед за чтением: тема → номер раздела --}}
                    <div class="toc-art" style="--c: {{ ($post->section?->is_active ? $post->section->colorOrDefault() : $post->category?->colorOrDefault()) ?? '#7b5cff' }}" aria-hidden="true">
                        <canvas data-lines="{{ $art = \App\Support\LineArt::forPost($post) }}" :data-lines="n ? 't:' + n : '{{ $art }}'" data-s="9" data-z="0.9"></canvas>
                    </div>
                @endif
                <p class="kicker mb-3">Содержание</p>
                <ol class="toc">
                    @foreach ($toc as $h)
                        <li class="lvl-{{ $h['level'] }}"><a href="#{{ $h['id'] }}" :class="active === '{{ $h['id'] }}' && 'is-active'">{{ $h['text'] }}</a></li>
                    @endforeach
                </ol>
            </nav>
        @endif
        <div class="card p-5 space-y-4">
            <p class="kicker">Реакции</p>
            @include('blog._reactions', ['vertical' => true])
            <div class="border-t border-[var(--line)] pt-4">@include('blog._share')</div>
        </div>
        @include('ads.slot', ['slot' => 'sidebar']){{-- A51 --}}
        <a href="#comments" class="card lift p-5 flex items-center gap-3">
            <span class="icon-tile">@include('partials.icon', ['i' => 'quote', 'c' => 'w-[19px] h-[19px]'])</span>
            <span><b class="block">{{ $commentsCount ? $commentsCount.' '.plural($commentsCount, 'комментарий', 'комментария', 'комментариев') : 'Обсудить' }}</b><span class="text-xs muted">{{ $post->allow_comments ? 'Поделитесь опытом' : 'Комментарии закрыты' }}</span></span>
        </a>
        {{-- A55 · материал основателя — короткий блок «Поддержать проект» --}}
        @if (app(\App\Support\Founder::class)->is($post->author))@include('partials.donate', ['compact' => true])@endif
    </aside>
</div>
@endsection
