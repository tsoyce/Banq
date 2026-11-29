{{--
    A90 · Народный рейтинг вида: банки, вклады, карты, пакеты, платёжные системы — по оценкам клиентов в стране витрины.
    $type, $meta (ReviewTargets::TYPES[type]), $rows [model, stats], $counts — сколько предметов с оценками у каждого вида.
--}}
@php use App\Services\Reviews\ReviewTargets; @endphp
@extends('layouts.app', [
    'title' => 'Народный рейтинг: '.mb_strtolower($meta['label']).' '.(country()?->genitive() ?? '').' по отзывам клиентов',
    'description' => 'Народный рейтинг — '.mb_strtolower($meta['label']).' '.(country()?->genitive() ?? '').' по оценкам клиентов. Каждый отзыв проверяет модератор.',
])

@section('content')
<div class="space-y-6">
    <header class="px-1 pt-1 space-y-3" data-reveal>
        <nav class="text-sm muted flex items-center gap-2"><a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span><a href="{{ route('ratings') }}" class="hover:text-[var(--text)]">Рейтинги</a><span class="faint">/</span><span>Народный</span></nav>
        <h1 class="font-display font-bold text-4xl sm:text-[2.75rem] leading-[1.05]">Народный рейтинг: <span class="text-grad">{{ mb_strtolower($meta['label']) }}</span></h1>
        <p class="muted max-w-2xl">Оценки клиентов{{ country() ? ' '.country()->locative() : '' }} — после проверки модератором. Пока отзывов мало, оценка тянется к средней по рынку, поэтому один восторженный отзыв не делает лидера.</p>
    </header>

    <nav class="rv-filter px-1" aria-label="Что оценивают">
        @foreach (ReviewTargets::TYPES as $k => $t)
            <a href="{{ route('ratings.people', $k) }}" class="chip {{ $type === $k ? 'is-active' : '' }}">@include('partials.icon', ['i' => $t['icon'], 'c' => 'w-3.5 h-3.5']) {{ $t['label'] }} <span class="tabular opacity-60">{{ $counts[$k] ?? 0 }}</span></a>
        @endforeach
    </nav>

    <div class="grid lg:grid-cols-[minmax(0,1fr)_340px] gap-5 items-start">
        <section class="card p-5 sm:p-7" data-reveal>
            @forelse ($rows as $i => $row)
                @php [$m, $st] = [$row['model'], $row['stats']]; @endphp
                <a href="{{ ReviewTargets::url($m) }}#reviews" class="rv-rank group">
                    <span class="rv-rank-n">{{ $i + 1 }}</span>
                    <span class="flex items-center gap-3 min-w-0">
                        @include('reviews._mark', ['m' => $m, 'type' => $type])
                        <span class="min-w-0">
                            <span class="block font-semibold truncate group-hover:underline">{{ ReviewTargets::name($m) }}</span>
                            <span class="block text-xs muted truncate">
                                @if ($type !== 'bank' && $type !== 'payment_system' && $m->bank){{ $m->bank->displayName() }} · @endif{{ $st['count'] }} {{ plural($st['count'], 'отзыв', 'отзыва', 'отзывов') }}@if ($st['recommend'] !== null) · {{ $st['recommend'] }}% рекомендуют@endif
                            </span>
                        </span>
                    </span>
                    <span class="rv-rank-score">
                        <b>{{ score_format($st['score']) }}</b>
                        <span class="block mt-1">@include('partials.stars', ['score' => $st['avg'], 'starSize' => 'w-3 h-3'])</span>
                    </span>
                </a>
            @empty
                <div class="text-center py-14">
                    <span class="icon-tile mx-auto">@include('partials.icon', ['i' => 'star'])</span>
                    <p class="font-semibold mt-3">Оценок пока нет</p>
                    <p class="text-sm muted mt-1 max-w-sm mx-auto">Откройте страницу продукта и расскажите о своём опыте — ваш отзыв может стать первым.</p>
                </div>
            @endforelse
        </section>
        <aside class="space-y-5 lg:sticky lg:top-[88px]">
            <section class="card card-brand p-6 space-y-3" data-reveal>
                <div class="orb-soft"></div>
                <p class="relative font-display font-bold text-xl">Как считаем</p>
                <p class="relative text-sm text-white/85">Оценки 1–5 из отзывов зарегистрированных клиентов. Один отзыв о предмете от человека, правка снова уходит на проверку.</p>
                <p class="relative text-sm text-white/85">Итог — взвешенное среднее: к оценкам добавляется {{ $prior['C'] }} «виртуальных» по {{ score_format($prior['m']) }}. В рейтинг банка входят отзывы и о его продуктах.</p>
            </section>
            <section class="card p-6 space-y-3" data-reveal>
                <p class="font-semibold">Другие рейтинги</p>
                <a href="{{ route('ratings') }}" class="list-row group">@include('partials.icon', ['i' => 'chart', 'c' => 'w-4 h-4 muted']) <span class="flex-1 group-hover:underline">Банки: три рейтинга рядом</span>@include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4 muted'])</a>
                <a href="{{ route('reviews.index') }}" class="list-row group">@include('partials.icon', ['i' => 'quote', 'c' => 'w-4 h-4 muted']) <span class="flex-1 group-hover:underline">Все отзывы</span>@include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4 muted'])</a>
            </section>
        </aside>
    </div>
</div>
@endsection
