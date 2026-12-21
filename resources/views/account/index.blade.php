{{-- A28 · Кабинет — обзор: голос в народном рейтинге, последние отзывы, что заполнить в профиле, избранные вклады, сравнения. --}}
@extends('layouts.app', ['title' => 'Личный кабинет'])

@section('content')
@php
    $todo = collect([
        ['done' => (bool) $user->avatar, 'label' => 'Фото', 'href' => route('account.settings').'#profile'],
        ['done' => (bool) ($user->city || $user->country_code), 'label' => 'Город и страна', 'href' => route('account.settings').'#profile'],
        ['done' => (bool) $user->bio, 'label' => 'Пара слов о себе', 'href' => route('account.settings').'#profile'],
        ['done' => (bool) ($user->family_name || $user->birthdate), 'label' => 'Личные данные', 'href' => route('account.settings').'#personal'], // A213
        ['done' => $stats['published'] + $stats['pending'] > 0, 'label' => 'Первый отзыв о банке', 'href' => route('account.reviews')],
        ['done' => $stats['favorites'] > 0, 'label' => 'Вклад в избранное', 'href' => route('deposits.index')],
    ]);
    $progress = (int) round($todo->where('done', true)->count() / $todo->count() * 100);
@endphp
<div class="space-y-6">
    @include('account._shell', ['tab' => 'index'])

    {{-- A582 · главный факт и последние отзывы — один ряд равной высоты (без «зубов»); счётчики — на вкладках --}}
    <section class="grid grid-cols-6 gap-4 lg:gap-6">
        <a href="{{ route('account.reviews') }}" class="card card-ink lift col-span-6 lg:col-span-2 p-6 lg:p-7 flex flex-col justify-between gap-6 min-h-[220px]" data-reveal>
            <div class="flex items-start justify-between gap-3">
                <span class="text-sm font-semibold opacity-70">Ваш голос в народном рейтинге</span>
                @include('partials.icon', ['i' => 'users', 'c' => 'w-5 h-5 opacity-60'])
            </div>
            <div>
                <p class="num-hero tabular leading-none" x-count="{{ $stats['published'] }}">{{ $stats['published'] }}</p>
                <p class="text-sm opacity-70 mt-2">{{ plural($stats['published'], 'отзыв опубликован', 'отзыва опубликовано', 'отзывов опубликовано') }} · {{ $stats['helpful'] }} «полезно»@if ($stats['pending']) · {{ $stats['pending'] }} на модерации@endif</p>
                @if ($level['next'])
                    <p class="text-xs opacity-60 mt-1">До ступени «{{ $level['next'] }}»@if ($level['need']): ещё {{ $level['need'] }} {{ plural($level['need'], 'отзыв', 'отзыва', 'отзывов') }}@endif</p>
                @endif
            </div>
        </a>

        <div class="card col-span-6 lg:col-span-4 p-6 lg:p-7" data-reveal style="--d:.06s">
            <div class="flex items-center justify-between gap-3">
                <div><p class="kicker">01 / Отзывы</p><h2 class="font-display font-bold text-xl mt-1">Последние отзывы</h2></div>
                <a href="{{ route('account.reviews') }}" class="btn btn-ghost !py-2 text-sm">Все @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>
            </div>
            @forelse ($recentReviews as $r)
                @include('account._review-row', ['r' => $r])
            @empty
                <div class="empty">
                    <span class="icon-tile">@include('partials.icon', ['i' => 'pen'])</span>
                    <div><p class="font-semibold">Вы ещё не писали отзывов</p></div>
                    <a href="{{ route('banks.index') }}" class="btn btn-primary">Выбрать банк</a>
                </div>
            @endforelse
        </div>
    </section>

    {{-- A582 · что ещё заполнить — полосой на всю ширину и только пока есть что заполнить --}}
    @if ($progress < 100)
        <section class="card card-soft p-5 lg:px-7 flex flex-col lg:flex-row lg:items-center gap-4 lg:gap-8" data-reveal>
            <div class="lg:w-60 shrink-0 space-y-2">
                <p class="font-semibold flex items-baseline justify-between gap-3">Профиль заполнен <span class="num-card tabular !text-2xl">{{ $progress }}<span class="text-[0.5em] muted ml-0.5">%</span></span></p>
                <div class="meter"><i style="width: {{ $progress }}%"></i></div>
            </div>
            <ul class="flex flex-wrap gap-2">
                @foreach ($todo->where('done', false) as $t)
                    <li><a href="{{ $t['href'] }}" class="chip !py-1.5 !px-3 font-semibold hover:!bg-[var(--card-2)]">@include('partials.icon', ['i' => 'plus', 'c' => 'w-3.5 h-3.5']) {{ $t['label'] }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif


    <section class="grid grid-cols-6 gap-4 lg:gap-6">{{-- A582 · без items-start: обе карточки одной высоты --}}
        <div class="card col-span-6 lg:col-span-3 p-6 lg:p-7" data-reveal>
            <div class="flex items-center justify-between gap-3 mb-3">
                <div><p class="kicker">02 / Избранное</p><h2 class="font-display font-bold text-xl mt-1">Избранные вклады</h2></div>
                <a href="{{ route('account.favorites') }}" class="btn btn-ghost !py-2 text-sm">Все @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>
            </div>
            @forelse ($deposits as $o)
                <a href="{{ route('deposits.show', $o->product) }}" class="list-row">
                    {{ $o->bank()->markHtml() }}
                    <span class="min-w-0 flex-1"><span class="block font-semibold truncate">{{ $o->product->name }}</span><span class="block text-xs muted truncate">{{ $o->bank()->displayName() }} · {{ $o->product->type->label() }}</span></span>
                    <span class="font-bold tabular text-lg">{{ rate_format($o->rate->rate) }}</span>
                </a>
            @empty
                <p class="text-sm muted py-4">Нажмите @include('partials.icon', ['i' => 'heart', 'c' => 'w-4 h-4 inline -mt-0.5']) у вклада в каталоге.</p>
                <a href="{{ route('deposits.index') }}" class="btn btn-primary">В каталог вкладов</a>
            @endforelse
        </div>

        <div class="card col-span-6 lg:col-span-3 p-6 lg:p-7" data-reveal style="--d:.06s">
            <div class="flex items-center justify-between gap-3 mb-3">
                <div><p class="kicker">03 / Сравнения</p><h2 class="font-display font-bold text-xl mt-1">Сохранённые сравнения</h2></div>
                <a href="{{ route('account.comparisons') }}" class="btn btn-ghost !py-2 text-sm">Все @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>
            </div>
            @forelse ($comparisons as $c)
                <a href="{{ $c->url() }}" class="list-row">
                    <span class="icon-tile">@include('partials.icon', ['i' => 'scale', 'c' => 'w-5 h-5'])</span>
                    <span class="min-w-0 flex-1"><span class="block font-semibold truncate">{{ $c->title }}</span>
                        <span class="block text-xs muted">{{ $c->kind()->count(count($c->product_ids)) }}{{-- A53 --}}@if ($c->amount) · {{ money_format($c->amount) }}@endif @if ($c->term_months) · {{ $c->term_months }} мес@endif · {{ $c->created_at->translatedFormat('j M') }}</span></span>
                    @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4 muted'])
                </a>
            @empty
                <p class="text-sm muted py-4">На странице сравнения нажмите «Сохранить».</p>
                <a href="{{ route('compare.index') }}" class="btn btn-ghost">К сравнению</a>
            @endforelse
        </div>
    </section>
</div>
@endsection
