{{-- A273 · Страница поиска: поле, вкладки разделов со счётчиками, результаты группами (на вкладке — один раздел целиком).
     Работает без JS: форма GET. --}}
@php
    $types = \App\Services\Search\SiteSearch::TYPES;
    $groups = $res['groups'] ?? [];
    $shown = $res['q'] ?? $q;
    $title = $q !== '' ? 'Поиск: '.$q : 'Поиск по сайту';
@endphp
@extends('layouts.app', ['title' => $title, 'robots' => 'noindex, follow'])

@section('content')
<div class="space-y-5 max-w-4xl">
    <section class="card p-5 sm:p-7 space-y-5" data-reveal>
        <nav class="text-sm muted flex items-center gap-2"><a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span><span>Поиск</span></nav>
        <h1 class="font-display font-bold text-3xl sm:text-4xl leading-tight">
            @if ($q !== '' && $res)
                {{ $res['total'] ? trans_choice(':n результат|:n результата|:n результатов', $res['total'], ['n' => number_format($res['total'], 0, ',', ' ')]) : 'Ничего не нашлось' }}
            @else
                Поиск
            @endif
        </h1>
        <form action="{{ route('search') }}" method="get" class="search-page-form" role="search">
            @include('partials.icon', ['i' => 'search', 'c' => 'w-5 h-5 faint shrink-0'])
            <input type="search" name="q" value="{{ $q }}" placeholder="Банк, карта, вклад, статья…" aria-label="Что найти" autocomplete="off" enterkeyhint="search" @if ($q === '') autofocus @endif>
            @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
            <button class="btn btn-primary">Найти</button>
        </form>
        @if ($res && $res['swapped'])
            <p class="text-sm muted">По «{{ $q }}» пусто, показываем «<span class="font-semibold text-[var(--text)]">{{ $res['swapped'] }}</span>».</p>
        @endif

        @if ($groups)
            <nav class="search-tabs" aria-label="Разделы">
                <a href="{{ route('search', ['q' => $shown]) }}" @class(['pill', 'is-active' => ! $type])>Всё <span class="count">{{ $res['total'] }}</span></a>
                @foreach ($types as $key => [$label, $icon])
                    @continue(! isset($groups[$key]))
                    <a href="{{ route('search', ['q' => $shown, 'type' => $key]) }}" @class(['pill', 'is-active' => $type === $key]) @if ($type === $key) aria-current="page" @endif>@include('partials.icon', ['i' => $icon, 'c' => 'w-4 h-4']) {{ $label }} <span class="count">{{ $groups[$key]['count'] }}</span></a>
                @endforeach
            </nav>
        @endif
    </section>

    @if ($q === '')
        <section class="card p-5 sm:p-7">
            <p class="label mb-3">Можно искать</p>
            <div class="flex flex-wrap gap-2">
                @foreach (['Halyk', 'Kaspi Gold', 'Visa Infinite', 'депозит', 'ипотека', 'Priority Pass'] as $ex)
                    <a href="{{ route('search', ['q' => $ex]) }}" class="pill">{{ $ex }}</a>
                @endforeach
            </div>
        </section>
    @elseif (! $groups)
        <section class="card p-7 text-center space-y-2">
            <p class="font-semibold">По «{{ $q }}» ничего нет</p>
            <p class="muted text-sm">Попробуйте одно слово, начало слова или другое написание.</p>
        </section>
    @else
        @foreach ($groups as $key => $g)
            @continue(! $g['items'])
            <section class="card p-5 sm:p-7" aria-labelledby="sg-{{ $key }}">
                <div class="flex items-center justify-between gap-3 mb-1">
                    <h2 id="sg-{{ $key }}" class="font-display font-bold text-lg flex items-center gap-2">@include('partials.icon', ['i' => $g['icon'], 'c' => 'w-5 h-5 muted']) {{ $g['label'] }} <span class="faint tabular text-base font-semibold">{{ $g['count'] }}</span></h2>
                    @if (! $type && $g['count'] > count($g['items']))
                        <a href="{{ route('search', ['q' => $shown, 'type' => $key]) }}" class="text-sm font-semibold muted hover:text-[var(--text)] whitespace-nowrap">Все {{ $g['count'] }} →</a>
                    @endif
                </div>
                <div>
                    @foreach ($g['items'] as $it)
                        <a href="{{ $it['url'] }}" class="search-result" @if (! empty($it['external'])) target="_blank" rel="noopener" @endif>
                            @if (! empty($it['mark'])){!! $it['mark'] !!}@else<span class="icon-tile !w-9 !h-9 muted">@include('partials.icon', ['i' => $g['icon'], 'c' => 'w-[18px] h-[18px]'])</span>@endif
                            <span class="min-w-0 flex-1">
                                <span class="search-result-title block">{!! $it['title_html'] !!}@if (! empty($it['external'])) @include('partials.icon', ['i' => 'external', 'c' => 'w-3.5 h-3.5 inline faint align-baseline'])@endif</span>
                                @if (! empty($it['sub']))<span class="block text-sm faint mt-0.5">{{ $it['sub'] }}</span>@endif
                                @if (! empty($it['snippet_html']))<span class="block text-sm muted mt-1.5 line-clamp-2">{!! $it['snippet_html'] !!}</span>@endif
                            </span>
                            @if (! empty($it['image']))<img src="{{ $it['image'] }}" {{ img_attrs($it['image'], '96px') }} alt="" class="search-result-cover" loading="lazy" decoding="async">@endif
                        </a>
                    @endforeach
                </div>
                @if ($type && $g['count'] > count($g['items']))
                    <p class="text-sm faint mt-3">Показаны первые {{ count($g['items']) }}. Уточните запрос, чтобы найти остальное.</p>
                @endif
            </section>
        @endforeach
    @endif
</div>
@endsection
