{{-- A102 · Новости рынка: лента заголовков из источников страны (регулятор, банки, СМИ) со ссылками на оригиналы. --}}
@extends('layouts.app', ['title' => 'Новости рынка'.($bank ? ' · '.$bank->displayName() : '').' '.(country()?->genitive() ? '— банки '.country()->genitive() : ''),
    'description' => 'Свежие новости банков и финансового рынка'.(country()?->genitive() ? ' '.country()->genitive() : '').': регулятор, банки, СМИ — заголовки и ссылки на первоисточники.'])

@section('content')
<div class="space-y-5">
    <section class="card p-7 space-y-5" data-reveal>
        <nav class="text-sm muted flex items-center gap-2"><a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span><a href="{{ route('blog.index') }}" class="hover:text-[var(--text)]">Журнал</a><span class="faint">/</span><span>Новости рынка</span></nav>
        <div>
            <h1 class="font-display font-bold text-4xl sm:text-[2.75rem] leading-[1.05]">Новости <span class="text-grad">рынка</span>@if ($bank) <span class="muted">· {{ $bank->displayName() }}</span>@endif</h1>
            <p class="muted mt-3 max-w-2xl">Что пишут регулятор, банки и деловые СМИ — заголовки и коротко, со ссылкой на первоисточник. Наши разборы и обзоры — в <a href="{{ route('blog.index') }}" class="underline underline-offset-4">журнале</a>.</p>
        </div>
        {{-- A166 · пустая лента — без одинокой кнопки «Все 0» --}}
        @if ($types->sum() > 0)
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('news.index', array_filter(['bank' => $bank?->slug])) }}" class="pill {{ $category ? '' : 'is-active' }}">Все <span class="faint tabular">{{ $types->sum() }}</span></a>
            @foreach (\App\Models\NewsSource::CATEGORIES as $k => $l)
                @continue(! ($types[$k] ?? 0))
                <a href="{{ route('news.index', array_filter(['type' => $k, 'bank' => $bank?->slug])) }}" class="pill {{ $category === $k ? 'is-active' : '' }}">{{ $l }} <span class="faint tabular">{{ $types[$k] }}</span></a>
            @endforeach
        </div>
        @endif
        @if ($banks->isNotEmpty())
            <div class="flex flex-wrap gap-1.5 text-sm">
                @if ($bank)<a href="{{ route('news.index', array_filter(['type' => $category])) }}" class="chip">✕ все банки</a>@endif
                @foreach ($banks as $b)
                    @continue($bank?->id === $b->id)
                    <a href="{{ route('news.index', array_filter(['type' => $category, 'bank' => $b->slug])) }}" class="chip hover:!bg-[var(--card-2)]">{{ $b->displayName() }}</a>
                @endforeach
            </div>
        @endif
    </section>

    <section class="card w-card" data-reveal>
        @if ($items->isEmpty())
            <div class="py-14 text-center space-y-2">
                <p class="font-display font-semibold text-xl">Новостей пока нет</p>
                <p class="muted">Источники собираются по расписанию — загляните чуть позже или почитайте <a class="underline" href="{{ route('blog.index') }}">журнал</a>.</p>
            </div>
        @else
            <ol class="news-list mnews-list">
                @foreach ($items as $i => $n)
                    <li>@include('news._row', ['n' => $n, 'lead' => $i === 0 && $items->onFirstPage()])</li>
                @endforeach
            </ol>
        @endif
    </section>
    {{ $items->links() }}
    <p class="faint text-xs">Заголовки и анонсы принадлежат источникам; мы показываем их со ссылкой на оригинал. Нашли ошибку или хотите убрать свой сайт из ленты — напишите нам.</p>
</div>
@endsection
