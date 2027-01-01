{{-- A33 · Каталог карт (fetch без перезагрузки). A619 · сверху вопрос «что в карте важнее всего», выбранное число гравируется на картах;
     остальные фильтры — под «Ещё условия». --}}
@php
    $kindTitle = count($filters->kinds) === 1 ? $filters->kinds[0]->plural().' карты' : 'Банковские карты';
    $kindTitle .= $filters->audience ? ' '.$filters->audience->forWhom() : ''; // A54
    $aud = $filters->audienceParam(); // A54 · текущая аудитория в ссылках
@endphp
@extends('layouts.app', ['title' => $kindTitle.' '.(country()?->genitive() ? 'банков '.country()->genitive() : ''), 'description' => 'Дебетовые и кредитные карты банков '.(country()?->genitive() ?? '').': кэшбэк, стоимость обслуживания, льготный период, платёжные системы и уровни карт, сравнение.'])

@section('content')
@php $catalogEmpty = ! array_sum($audienceCounts) && ! $filters->activeCount(); @endphp {{-- A36, A54: пусто во всей стране, а не в выбранной вкладке --}}
<div x-data="cardFilters({ sort: '{{ $filters->sort }}' })" class="space-y-5">

    <div class="space-y-3 px-1">
        <nav class="text-sm muted flex items-center gap-2"><a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span><h1 class="inline">Карты @if ($filters->audience){{ $filters->audience->forWhom() }} @endif банков {{ country()?->genitive() }}</h1></nav>
        {{-- A54 · физлица / бизнес — первая развилка каталога, вид карты — вторая --}}
        <nav class="aud-tabs" aria-label="Для кого">
            @foreach (\App\Enums\CardAudience::cases() as $a)
                <a href="{{ route('cards.index', array_filter(['audience' => $filters->audienceParam($a), 'kind' => array_map(fn ($k) => $k->value, $filters->kinds)])) }}" @class(['is-active' => $filters->audience === $a]) title="{{ $a->hint() }}"
                   @if ($filters->audience === $a) aria-current="page" @endif>@include('partials.icon', ['i' => $a->icon(), 'c' => 'w-4 h-4']) {{ $a->label() }} <span class="count">{{ $audienceCounts[$a->value] ?? 0 }}</span></a>
            @endforeach
            <a href="{{ route('cards.index', array_filter(['audience' => 'all', 'kind' => array_map(fn ($k) => $k->value, $filters->kinds)])) }}" @class(['is-active' => $filters->audience === null])>Все <span class="count">{{ array_sum($audienceCounts) }}</span></a>
        </nav>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('cards.index', array_filter(['audience' => $aud])) }}" class="pill {{ ! $filters->kinds ? 'is-active' : '' }}">Все виды <span class="faint tabular">{{ array_sum($kindCounts) }}</span></a>
            @foreach (\App\Enums\CardKind::cases() as $k)
                @continue(! ($kindCounts[$k->value] ?? 0))
                <a href="{{ route('cards.index', array_filter(['kind' => [$k->value], 'audience' => $aud])) }}" class="pill {{ $filters->kinds === [$k] ? 'is-active' : '' }}">{{ $k->plural() }} <span class="faint tabular">{{ $kindCounts[$k->value] }}</span></a>
            @endforeach
            <a href="{{ route('payment-systems.index') }}" class="pill">@include('partials.icon', ['i' => 'globe', 'c' => 'w-4 h-4 text-[var(--brand-2)]']) Платёжные системы</a>
        </div>
    </div>

    @if ($catalogEmpty)
            {{-- A36 · пустой каталог: вместо «Кэшбэк до —» и «0 карт · 0 банков» --}}
            @include('partials.catalog-soon', [
                'class' => '',
                'title' => 'Карты банков скоро будут здесь',
                'text' => 'Дебетовые и кредитные карты с условиями и тарифами.',
                'items' => [['star', 'Кэшбэк', 'по категориям и на всё'], ['wallet', 'Обслуживание', 'сколько стоит в год'], ['clock', 'Льготный период', 'и ставка по кредитке'], ['globe', 'Уровни карт', 'Gold, Platinum, Infinite']],
                'links' => [['Платёжные системы', route('payment-systems.index'), 'globe'], ['Вклады', route('deposits.index'), 'piggy']],
            ])
    @else
        <form x-ref="form" action="{{ route('cards.index') }}" method="get" class="card dep-ask" data-reveal
              @change="changed()" @input.debounce.450ms="$event.target.matches('[data-live]') && changed()" @submit.prevent="changed()">
            <p class="ask-line">В карте важнее всего</p>
            <div class="flex flex-wrap gap-2" role="group" aria-label="Что важнее">
                @foreach ($focuses as $k)
                    <a href="{{ route('cards.index', $filters->query(['sort' => $k === 'score' ? null : $k])) }}" class="check-pill ask-pill" :class="sort === '{{ $k }}' && 'is-on'" :aria-pressed="sort === '{{ $k }}'" role="button"
                       @click.prevent="focus('{{ $k }}')" @keydown.space.prevent="focus('{{ $k }}')">{{ \App\Services\Cards\CardFilters::FOCUS[$k] }}</a>
                @endforeach
            </div>
            @php $extra = $filters->activeCount(); @endphp
            <details class="ask-more" @if ($extra) open @endif>
                <summary>@include('partials.icon', ['i' => 'filter', 'c' => 'w-4 h-4']) Ещё условия @if ($extra)<span class="chip !bg-[var(--ink)] !text-[var(--ink-text)]">{{ $extra }}</span>@endif @include('partials.icon', ['i' => 'down', 'c' => 'w-4 h-4 ask-more-i'])</summary>
                <div class="ask-more-in">
                <label class="relative block">
                    <span class="absolute left-3.5 top-1/2 -translate-y-1/2 faint">@include('partials.icon', ['i' => 'search', 'c' => 'w-4 h-4'])</span>
                    <input type="search" name="q" value="{{ $filters->q }}" placeholder="Банк или карта" class="input !pl-10" data-live>
                </label>

                <fieldset>
                    <legend class="label mb-2.5">Вид карты</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (\App\Enums\CardKind::cases() as $k)
                            <label class="check-pill" title="{{ $k->hint() }}">
                                <input type="checkbox" name="kind[]" value="{{ $k->value }}" class="sr-only" @checked($filters->hasKind($k))>
                                {{ $k->label() }} <span class="count">{{ $kindCounts[$k->value] ?? 0 }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                @if ($systems->isNotEmpty())
                    <fieldset>
                        <legend class="label mb-2.5">Платёжная система</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($systems as $ps)
                                <label class="check-pill">
                                    <input type="checkbox" name="system[]" value="{{ $ps->slug }}" class="sr-only" @checked(in_array($ps->slug, $filters->systems, true))>
                                    {{ $ps->displayName() }} <span class="count">{{ $ps->cards_here }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                <fieldset class="space-y-1">
                    <legend class="label mb-1.5">Условия</legend>
                    <label class="switch">Бесплатное обслуживание<input type="checkbox" name="free" value="1" class="sr-only" @checked($filters->free)><i></i></label>
                    <label class="switch">С кэшбэком<input type="checkbox" name="cashback" value="1" class="sr-only" @checked($filters->cashback)><i></i></label>
                    <label class="switch">Оформить онлайн<input type="checkbox" name="online" value="1" class="sr-only" @checked($filters->online)><i></i></label>
                </fieldset>

                <fieldset>
                    <legend class="label mb-2.5">Возможности</legend>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach (array_slice(config('banq.cards.features'), 0, 10, true) as $key => $label)
                            <label class="check-pill !text-[0.8rem] !py-1.5"><input type="checkbox" name="feature[]" value="{{ $key }}" class="sr-only" @checked(in_array($key, $filters->features, true))>{{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>

                @if (count($currencies) > 1)
                    <fieldset>
                        <legend class="label mb-2.5">Валюта счёта</legend>
                        <div class="seg flex-wrap">
                            <label><input type="radio" name="currency" value="" class="sr-only" @checked(! $filters->currency) data-default>Любая</label>
                            @foreach ($currencies as $cur)
                                <label><input type="radio" name="currency" value="{{ $cur }}" class="sr-only" @checked($filters->currency === $cur)>{{ $cur }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                <fieldset>
                    <legend class="label mb-2.5">Сегмент</legend>
                    <select name="segment" class="input">
                        <option value="">Любой</option>
                        @foreach (\App\Models\Card::SEGMENTS as $v => $l)<option value="{{ $v }}" @selected($filters->segment === $v)>{{ $l }}</option>@endforeach
                    </select>
                </fieldset>

                @if ($banks->isNotEmpty())
                    <fieldset x-data="{ all: false }" class="dep-more-banks">
                        <legend class="label mb-2.5">Банк</legend>
                        <div class="grid sm:grid-cols-2 gap-0.5">
                            @foreach ($banks as $i => $b)
                                <label class="flex items-center gap-3 rounded-xl px-1.5 py-1.5 cursor-pointer hover:bg-[var(--card-2)] transition" @if ($i >= 6 && ! in_array($b->slug, $filters->banks, true)) x-show="all" x-cloak @endif>
                                    <input type="checkbox" name="bank[]" value="{{ $b->slug }}" class="w-4 h-4 accent-[var(--ink)]" @checked(in_array($b->slug, $filters->banks, true))>
                                    {{ $b->markHtml('!w-6 !h-6 !text-[0.42rem]') }}
                                    <span class="text-sm font-medium flex-1 truncate">{{ $b->displayName() }}</span>
                                    <span class="text-xs faint tabular">{{ $b->cards_here }}</span>
                                </label>
                            @endforeach
                        </div>
                        @if ($banks->count() > 6)
                            <button type="button" class="text-sm font-semibold mt-2 px-1.5 muted hover:text-[var(--text)]" @click="all = !all" x-text="all ? 'Свернуть' : 'Все банки ({{ $banks->count() }})'">Все банки</button>
                        @endif
                    </fieldset>
                @endif

                </div>
            </details>
            <input type="hidden" name="sort" value="{{ $filters->sort }}" x-ref="sort">
            @if ($aud)<input type="hidden" name="audience" value="{{ $aud }}">@endif {{-- A54 --}}
            <noscript><button type="submit" class="btn btn-primary">Показать</button></noscript>
            @if ($extra)<a href="{{ route('cards.index', array_filter(['audience' => $aud])) }}" class="ask-reset" @click.prevent="reset()">Сбросить всё</a>@endif
        </form>

        <div id="card-results" class="min-w-0" :class="loading && 'is-loading'">
            @include('cards._results')
        </div>
    @endif
</div>
@endsection
