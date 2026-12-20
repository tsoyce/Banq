{{-- A301 · Авторский рейтинг: шапка с лидером, таблица мест с баллами по критериям (на телефоне — карточки), вывод, плюсы и минусы, методика, материалы. --}}
@use('App\Services\Ratings\AuthorSubjects')
@php
    $leader = $rows->first();
    $meta = $rating->subjectMeta();
    $updated = $rows->max('updated_at') ?? $rating->updated_at;
@endphp
@extends('layouts.app', [
    'title' => $rating->title.' — авторский рейтинг',
    'description' => $rating->lead ?: 'Авторский рейтинг «'.$rating->title.'»: места, баллы по критериям, плюсы и минусы.',
])

@section('content')
<div class="space-y-6">
    <nav class="text-sm muted flex items-center gap-2 px-1 flex-wrap">
        <a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span>
        <a href="{{ route('ratings') }}" class="hover:text-[var(--text)]">Рейтинги</a><span class="faint">/</span>
        <a href="{{ route('ratings.author') }}" class="hover:text-[var(--text)]">Авторские</a>
    </nav>

    @unless ($rating->isPublished())
        <p class="card px-5 py-3 text-sm" role="status">Черновик — виден только редакции.</p>
    @endunless

    <section class="grid grid-cols-6 gap-4 lg:gap-6">
        <header class="card card-brand col-span-6 md:col-span-4 p-6 lg:p-8 min-h-[260px] flex flex-col justify-between gap-6" data-reveal>
            <div class="orb-soft"></div>
            <span class="chip !bg-white/15 !text-white w-fit relative">@include('partials.icon', ['i' => 'crown', 'c' => 'w-3.5 h-3.5']) авторский рейтинг</span>
            <div class="relative">
                <h1 class="font-display font-bold text-4xl sm:text-5xl leading-[1.04] tracking-[-.02em]">{{ $rating->title }}</h1>
                @if ($rating->lead)<p class="mt-3 text-white/80 max-w-xl text-lg">{{ $rating->lead }}</p>@endif
            </div>
            <div class="relative flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-white/80">
                @if ($author)
                    <a href="{{ route('author') }}" class="flex items-center gap-2 font-semibold text-white hover:underline">
                        <span class="w-8 h-8 rounded-full overflow-hidden bg-white/20 grid place-items-center">@if ($author->avatarUrl())<img src="{{ $author->avatarUrl() }}" {{ img_attrs($author->avatarUrl(), '64px') }} alt="" class="w-full h-full object-cover">@else<img src="{{ asset('images/brand/ta-tsoy.svg') }}" alt="" class="w-5 h-5">@endif</span>
                        {{ $author->name }}
                    </a>
                @endif
                <span>{{ $rows->count() }} {{ plural($rows->count(), 'участник', 'участника', 'участников') }}</span>
                <span>{{ count($criteria) }} {{ plural(count($criteria), 'критерий', 'критерия', 'критериев') }}</span>
                @if ($updated)<span>обновлён {{ $updated->translatedFormat('j F Y') }}</span>@endif
            </div>
        </header>
        @if ($leader)
            <a href="#row-{{ $leader->id }}" class="card card-ink lift col-span-6 md:col-span-2 p-6 lg:p-7 flex flex-col justify-between gap-6" data-reveal style="--d:.06s">
                <div class="flex items-start justify-between gap-3">
                    <span class="text-sm font-semibold opacity-70">Первое место</span>
                    @include('ratings._subject_mark', ['m' => $leader->rateable])
                </div>
                <p class="num-hero">{{ $rating->fmt($leader->total) }}<sup class="text-[.32em] font-semibold align-[1.4em] ml-1 opacity-60">/ {{ $rating->scale }}</sup></p>
                <p class="font-semibold truncate">{{ AuthorSubjects::name($leader->rateable) }}</p>
            </a>
        @else
            <div class="card card-ink col-span-6 md:col-span-2 p-6 lg:p-7 flex items-end" data-reveal><p class="opacity-70">Оценки появятся скоро.</p></div>
        @endif
    </section>

    @if ($rows->isNotEmpty())
    <section class="card p-3 sm:p-5" id="table" data-reveal>
        <div class="px-3 pt-2 pb-4">
            <p class="kicker"><b>01</b> / места</p>
            <h2 class="font-display font-bold text-[22px] sm:text-2xl mt-1">{{ $meta['label'] }} по местам</h2>
        </div>

        {{-- Десктоп: таблица с баллами по критериям --}}
        <div class="hidden lg:block overflow-x-auto">
            <table class="table tabular author-table">
                <thead><tr>
                    <th class="w-12">#</th><th>{{ $meta['one'] }}</th>
                    @foreach ($criteria as $cr)<th class="!text-center" title="{{ $cr['hint'] }}">{{ $cr['label'] }}</th>@endforeach
                    <th class="!text-right">Итог</th>
                </tr></thead>
                <tbody>
                @foreach ($rows as $e)
                    @php($m = $e->rateable)
                    <tr id="row-{{ $e->id }}" class="scroll-mt-32">
                        <td><span class="author-place {{ $e->place <= 3 ? 'is-top' : '' }}">{{ $e->place }}</span></td>
                        <td>
                            <a href="{{ AuthorSubjects::url($m) }}" class="flex items-center gap-3 font-semibold hover:underline">@include('ratings._subject_mark', ['m' => $m])<span class="min-w-0"><span class="block">{{ AuthorSubjects::name($m) }}</span>@if ($b = AuthorSubjects::bankOf($m))<span class="block text-xs muted font-normal">{{ $b->displayName() }}</span>@endif</span></a>
                            @if ($e->verdict)<p class="text-sm muted mt-2 max-w-md">{{ $e->verdict }}</p>@endif
                            @include('ratings.author._pros', ['e' => $e])
                        </td>
                        @foreach ($criteria as $cr)
                            @php($v = $e->scoreOf($cr['key']))
                            <td class="!text-center"><span class="score-chip" style="--p: {{ $rating->percent($v) }}%">{{ $v === null ? '—' : $rating->fmt($v) }}</span></td>
                        @endforeach
                        <td class="!text-right"><b class="text-xl">{{ $rating->fmt($e->total) }}</b><span class="meter block mt-1.5 w-20 ml-auto"><i style="width: {{ $rating->percent($e->total) }}%; background: var(--grad)"></i></span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        {{-- Телефон и планшет: карточки --}}
        <div class="lg:hidden grid gap-3 px-1">
            @foreach ($rows as $e)
                @php($m = $e->rateable)
                <article id="row-{{ $e->id }}-m" class="plate p-4 space-y-3">
                    <div class="flex items-center gap-3">
                        <span class="author-place {{ $e->place <= 3 ? 'is-top' : '' }}">{{ $e->place }}</span>
                        @include('ratings._subject_mark', ['m' => $m])
                        <a href="{{ AuthorSubjects::url($m) }}" class="flex-1 min-w-0"><span class="block font-semibold truncate">{{ AuthorSubjects::name($m) }}</span>@if ($b = AuthorSubjects::bankOf($m))<span class="block text-xs muted truncate">{{ $b->displayName() }}</span>@endif</a>
                        <b class="tabular text-2xl">{{ $rating->fmt($e->total) }}</b>
                    </div>
                    <div class="grid grid-cols-2 gap-x-4 gap-y-2">
                        @foreach ($criteria as $cr)
                            @php($v = $e->scoreOf($cr['key']))
                            <div class="text-xs"><div class="flex justify-between gap-2"><span class="muted truncate">{{ $cr['label'] }}</span><b class="tabular">{{ $v === null ? '—' : $rating->fmt($v) }}</b></div><span class="meter block mt-1"><i style="width: {{ $rating->percent($v) }}%; background: var(--grad)"></i></span></div>
                        @endforeach
                    </div>
                    @if ($e->verdict)<p class="text-sm muted">{{ $e->verdict }}</p>@endif
                    @include('ratings.author._pros', ['e' => $e])
                </article>
            @endforeach
        </div>
    </section>
    @endif

    <div class="grid lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] gap-5 items-start">
        <section class="card p-6 lg:p-7" id="method" data-reveal>
            <p class="kicker"><b>02</b> / методика</p>
            <h2 class="font-display font-bold text-[22px] sm:text-2xl mt-1">Как оценивал</h2>
            @if ($rating->method)<div class="mt-3 space-y-3 text-[15px] leading-relaxed">@foreach (preg_split('/\R{2,}/u', trim($rating->method)) as $para)<p>{!! nl2br(e($para)) !!}</p>@endforeach</div>@endif
            <div class="grid sm:grid-cols-2 gap-3 mt-5">
                @foreach ($criteria as $cr)
                    <div class="plate p-4">
                        <div class="flex justify-between gap-3 text-sm"><span class="font-semibold">{{ $cr['label'] }}</span><b class="tabular">{{ $rating->weightShare($cr['key']) }}%</b></div>
                        <span class="meter block mt-2"><i style="width: {{ $rating->weightShare($cr['key']) }}%; background: var(--grad)"></i></span>
                        @if ($cr['hint'])<p class="text-xs muted mt-2">{{ $cr['hint'] }}</p>@endif
                    </div>
                @endforeach
            </div>
            <p class="text-xs muted mt-4">Баллы 0–{{ $rating->scale }}. Итог — среднее с весами. Мнение автора, не реклама.</p>
        </section>
        <aside class="space-y-5 min-w-0">
            @if ($posts->isNotEmpty())
                <section class="card p-5 sm:p-6" data-reveal>
                    <h2 class="font-display font-bold text-xl mb-2">К рейтингу</h2>
                    @foreach ($posts as $p)
                        <a href="{{ $p->url() }}" class="list-row group items-start"><span class="w-16 h-12 rounded-xl overflow-hidden shrink-0">@include('blog._cover', ['post' => $p, 'imgSizes' => '64px'])</span><span class="font-semibold leading-snug line-clamp-2 group-hover:underline underline-offset-4">{{ $p->title }}</span></a>
                    @endforeach
                </section>
            @endif
            @if ($others->isNotEmpty())
                <section class="card p-5 sm:p-6" data-reveal>
                    <h2 class="font-display font-bold text-xl mb-2">Другие рейтинги</h2>
                    @foreach ($others as $o)
                        <a href="{{ $o->url() }}" class="list-row group"><span class="icon-tile">@include('partials.icon', ['i' => AuthorSubjects::meta($o->subject)['icon']])</span><span class="flex-1 min-w-0 font-semibold truncate group-hover:underline">{{ $o->title }}</span>@include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4 muted'])</a>
                    @endforeach
                </section>
            @endif
        </aside>
    </div>
</div>
@endsection
