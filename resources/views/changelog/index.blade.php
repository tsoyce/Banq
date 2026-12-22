{{-- A110 · Что нового: текущая версия сайта и все выпуски простыми словами (источник — changelog/*.md). --}}
@extends('layouts.app', [
    'title' => 'Что нового — версии '.settings('site.name'),
    'description' => 'Версии '.settings('site.name').' и что в них нового.',
])

@push('head')
    <link rel="canonical" href="{{ route('changelog') }}">
@endpush

@section('content')
<div class="space-y-6" x-data="{ kind: '' }">
    <header class="px-1 pt-1 space-y-3" data-reveal>
        <nav class="text-sm muted flex items-center gap-2"><a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span><span>Что нового</span></nav>
        <h1 class="font-display font-bold text-4xl sm:text-[2.75rem] leading-[1.05]">Что <span class="text-grad">нового</span></h1>
    </header>

    @if ($current)
        <section class="grid grid-cols-6 gap-4 lg:gap-6">
            <a href="#{{ $current['anchor'] }}" class="card card-ink col-span-6 md:col-span-4 p-6 lg:p-8 min-h-[220px] flex flex-col justify-between gap-6 cl-hero" data-reveal>
                <span class="chip w-fit cl-ink-chip">@include('partials.icon', ['i' => 'clock', 'c' => 'w-3.5 h-3.5']) текущая версия</span>
                <div class="flex flex-wrap items-end justify-between gap-6">
                    <p class="font-display font-bold text-[64px] sm:text-[88px] leading-none tracking-[-.05em] tabular">v{{ $current['version'] }}</p>
                    <div class="max-w-sm">
                        <p class="opacity-60 text-sm">{{ $current['date']->translatedFormat('j F Y') }}</p>
                        <p class="font-semibold text-lg mt-1">{{ $current['title'] }}</p>
                    </div>
                </div>
            </a>
            <div class="card col-span-6 md:col-span-2 p-6 flex flex-col justify-between gap-5" data-reveal>
                <div>
                    <p class="kicker">Всего выпусков</p>
                    <p class="font-display font-bold text-5xl tabular mt-1">{{ count($releases) }}</p>
                    <p class="muted text-sm mt-1">с {{ end($releases)['date']->translatedFormat('j F Y') }}</p>
                </div>
                <ul class="grid grid-cols-2 gap-2 text-sm">
                    @foreach (\App\Support\Changelog::KINDS as [$k, $label])
                        @if ($k !== 'tech' && ($counts[$k] ?? 0))
                            <li class="cl-count is-{{ $k }}"><b class="tabular">{{ $counts[$k] }}</b> {{ mb_strtolower($label) }}</li>
                        @endif
                    @endforeach
                </ul>
            </div>
        </section>

        <div class="flex flex-wrap gap-2" role="group" aria-label="Показать изменения">
            <button type="button" class="pill" :class="kind === '' && 'is-active'" @click="kind = ''">Все</button>
            @foreach (\App\Support\Changelog::KINDS as [$k, $label])
                <button type="button" class="pill" :class="kind === '{{ $k }}' && 'is-active'" @click="kind = '{{ $k }}'">{{ $label }}</button>
            @endforeach
        </div>

        <ol class="cl-list">
            @foreach ($shown as $r)
                <li id="{{ $r['anchor'] }}" class="cl-item" data-kinds="{{ implode(' ', array_keys($r['kinds'])) }}"
                    x-show="!kind || $el.dataset.kinds.split(' ').includes(kind)" :data-only="kind">
                    <div class="cl-meta">
                        <a href="#{{ $r['anchor'] }}" class="cl-ver tabular">v{{ $r['version'] }}</a>
                        <time datetime="{{ $r['date']->toDateString() }}" class="text-sm faint">{{ $r['date']->translatedFormat('j F Y') }}</time>
                        @if ($loop->first)<span class="chip w-fit">сейчас на сайте</span>@endif
                    </div>
                    <article class="card cl-card">
                        <h2 class="font-display font-bold text-xl sm:text-2xl leading-tight">{{ $r['title'] }}</h2>
                        @if ($r['summary'])<p class="muted mt-2">{{ $r['summary'] }}</p>@endif
                        <div class="cl-body">{!! $r['html'] !!}</div>
                    </article>
                </li>
            @endforeach
        </ol>
        @if (count($shown) < count($releases))
            {{-- A596 · ссылка на старый выпуск (/changelog#v0-35) сама открывает всю историю --}}
            <div class="text-center" x-init="if (/^#v/.test(location.hash) && !document.getElementById(location.hash.slice(1))) location.replace(@js(route('changelog', ['all' => 1])) + location.hash)">
                <a href="{{ route('changelog', ['all' => 1]) }}#{{ $releases[count($shown)]['anchor'] }}" class="btn btn-ghost">Показать остальные · {{ count($releases) - count($shown) }}</a>
            </div>
        @endif
    @else
        <div class="card p-10 text-center muted">Журнал изменений пока пуст.</div>
    @endif
</div>
@endsection
