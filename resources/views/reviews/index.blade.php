{{--
    A90 · Лента всех отзывов страны: фильтр по виду предмета и оценке, сортировка, лидеры народного рейтинга по видам.
    $reviews (paginator), $type, $score, $sort, $counts [вид => число], $total, $leaders [вид => [model, stats]×3].
--}}
@php
    use App\Services\Reviews\ReviewTargets;
    $link = fn (array $p) => route('reviews.index', array_filter(array_merge(['type' => $type, 'score' => $score, 'sort' => $sort === 'new' ? null : $sort], $p)));
@endphp
@extends('layouts.app', [
    'title' => 'Отзывы клиентов о банках, вкладах и картах '.(country()?->genitive() ?? ''),
    'description' => 'Отзывы клиентов о банках '.(country()?->genitive() ?? '').', вкладах, картах, пакетах услуг и платёжных системах — проверены модератором.',
])

@section('content')
<div class="space-y-6">
    <header class="px-1 pt-1 space-y-3" data-reveal>
        <nav class="text-sm muted flex items-center gap-2"><a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span><a href="{{ route('ratings') }}" class="hover:text-[var(--text)]">Рейтинги</a><span class="faint">/</span><span>Отзывы</span></nav>
        <h1 class="font-display font-bold text-4xl sm:text-[2.75rem] leading-[1.05]">Отзывы <span class="text-grad">клиентов</span></h1>
        @if ($total)<p class="muted max-w-2xl">{{ $total }} {{ plural($total, 'отзыв', 'отзыва', 'отзывов') }} о банках и их продуктах{{ country() ? ' '.country()->locative() : '' }}. Все проверены модератором.</p>@endif{{-- A516: при нуле — без «0 отзывов» --}}
    </header>

    <div class="grid lg:grid-cols-[minmax(0,1fr)_340px] gap-5 items-start">
        <section class="card p-5 sm:p-7" data-reveal>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <nav class="rv-filter" aria-label="О чём отзывы">
                    <a href="{{ $link(['type' => null]) }}" class="chip {{ $type ? '' : 'is-active' }}">Все <span class="tabular opacity-60">{{ $total }}</span></a>
                    @foreach (ReviewTargets::TYPES as $k => $t)
                        @if ($counts[$k] ?? 0)<a href="{{ $link(['type' => $k]) }}" class="chip {{ $type === $k ? 'is-active' : '' }}">{{ $t['label'] }} <span class="tabular opacity-60">{{ $counts[$k] }}</span></a>@endif
                    @endforeach
                </nav>
                <nav class="seg" aria-label="Сортировка">
                    <a href="{{ $link(['sort' => null]) }}" class="{{ $sort === 'new' ? 'is-active' : 'muted' }}">Новые</a>
                    <a href="{{ $link(['sort' => 'helpful']) }}" class="{{ $sort === 'helpful' ? 'is-active' : 'muted' }}">Полезные</a>
                </nav>
            </div>
            @if ($total){{-- A516: фильтр по оценке — когда есть что фильтровать --}}
            <nav class="rv-filter rv-scores mt-3" aria-label="Оценка">
                <a href="{{ $link(['score' => null]) }}" class="chip {{ $score ? '' : 'is-active' }}">Любая оценка</a>
                @foreach ([5, 4, 3, 2, 1] as $n)<a href="{{ $link(['score' => $n]) }}" class="chip {{ $score === $n ? 'is-active' : '' }}">{{ $n }}★</a>@endforeach
            </nav>
            @endif
            <div class="mt-3">
                @forelse ($reviews as $r)
                    @include('reviews._item', ['r' => $r, 'showTarget' => true, 'compact' => false])
                @empty
                    <div class="text-center py-14">
                        <span class="icon-tile mx-auto">@include('partials.icon', ['i' => 'quote'])</span>
                        <p class="font-semibold mt-3">{{ $type || $score ? 'Под фильтр ничего не подошло' : 'Отзывов пока нет' }}</p>
                        <a href="{{ route('banks.index') }}" class="btn btn-ghost mt-4">Выбрать банк</a>
                    </div>
                @endforelse
            </div>
            @if ($reviews->hasPages())<div class="pt-4 border-t border-[var(--line)]">{{ $reviews->links() }}</div>@endif
        </section>

        <aside class="space-y-5 lg:sticky lg:top-[88px]">
            @forelse ($leaders as $k => $rows)
                <section class="card p-6" data-reveal>
                    <div class="flex items-center justify-between gap-3">
                        <p class="font-display font-bold text-lg">{{ ReviewTargets::TYPES[$k]['label'] }}</p>
                        <a href="{{ route('ratings.people', $k) }}" class="text-sm font-semibold muted hover:text-[var(--text)]">Рейтинг →</a>
                    </div>
                    <ol class="mt-2">
                        @foreach ($rows as $i => $row)
                            <li><a href="{{ ReviewTargets::url($row['model']) }}#reviews" class="list-row group">
                                <span class="w-4 text-sm font-bold tabular {{ $i ? 'muted' : '' }}">{{ $i + 1 }}</span>
                                @include('reviews._mark', ['m' => $row['model'], 'type' => $k])
                                <span class="flex-1 min-w-0 font-medium truncate group-hover:underline">{{ ReviewTargets::name($row['model']) }}</span>
                                <b class="tabular">{{ score_format($row['stats']['score']) }}</b>
                            </a></li>
                        @endforeach
                    </ol>
                </section>
            @empty
                <section class="card card-brand p-6" data-reveal><div class="orb-soft"></div>
                    <p class="relative font-display font-bold text-xl">Народный рейтинг</p>
                    <p class="relative text-sm text-white/85 mt-2">Лидеры появятся с первыми отзывами.</p>
                </section>
            @endforelse
        </aside>
    </div>
</div>
@endsection
