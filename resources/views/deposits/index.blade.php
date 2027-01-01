{{-- A14 · Каталог вкладов. Фильтры — GET-форма; с JS список обновляется без перезагрузки (depositFilters в resources/js/app.js).
     A618 · каталог начинается с вопроса «сколько и на сколько»: сумма, срок и три условия крупно, остальное — под «Ещё условия».
     Рядом — что принесёт больше всего, ниже строки по доходу. Срок по умолчанию — год, ?term=all — любой. --}}
@extends('layouts.app', ['title' => 'Вклады банков '.(country()?->genitive() ?? ''), 'description' => 'Каталог депозитов банков '.(country()?->genitive() ?? '').': ставки, ГЭСВ, условия пополнения и снятия, сравнение и калькулятор дохода.'])

@section('content')
@php
    $sym = currency_symbol($filters->currency);
    $def = (int) ($filters->amountDefault ?? \App\Services\Deposits\DepositFilters::sampleAmount($filters->currency));
    $terms = [3 => '3 месяца', 6 => 'полгода', 12 => 'год', 24 => '2 года'];
    if ($filters->term && ! isset($terms[$filters->term])) { $terms[$filters->term] = $filters->term.' мес.'; ksort($terms); }
    $extra = count($filters->types) + count($filters->banks) + (int) ($filters->currency !== $filters->baseCurrency) + (int) ($filters->q !== null)
        + (int) ($filters->interest !== null) + (int) $filters->capitalized + (int) $filters->noPenalty;
@endphp
<div x-data="depositFilters({ base: '{{ $filters->baseCurrency }}', term: '{{ $filters->term ?? 'all' }}', amount: {{ (int) $filters->sum() }}, preset: {{ $filters->termDefault ? 'true' : 'false' }} })" class="space-y-5">
    <nav class="text-sm muted flex items-center gap-2 px-1"><a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span><h1 class="inline">Вклады банков {{ country()?->genitive() }}</h1></nav>

    {{-- A205 · Виды вкладов — вкладками: образовательные, жилстройсбережения, ПДС не смешиваются с обычными вкладами --}}
    @if (count($kindCounts) > 1)
        @php $kindNow = $filters->kind; @endphp
        <x-hscroll label="Вид вклада" data-reveal>
            @foreach ($kindCounts as $k => $c)
                @php $kk = \App\Enums\DepositKind::from($k); @endphp
                <a href="{{ route('deposits.index', $filters->query(['kind' => $kk === \App\Enums\DepositKind::Standard ? null : $k, 'type' => null])) }}" title="{{ $kk->hint() }}"
                   class="pill whitespace-nowrap {{ $kindNow === $kk ? 'is-active' : '' }}">{{ $kk->tab() }} <span class="count">{{ $c }}</span></a>
            @endforeach
            <a href="{{ route('deposits.index', $filters->query(['kind' => 'all', 'type' => null])) }}" class="pill whitespace-nowrap {{ $kindNow === null ? 'is-active' : '' }}">Все <span class="count">{{ array_sum($kindCounts) }}</span></a>
        </x-hscroll>
        @if ($kindNow?->isSpecial())
            <p class="plate px-5 py-4 text-sm flex gap-3 items-start" data-reveal>@include('partials.icon', ['i' => 'info', 'c' => 'w-4 h-4 mt-0.5 flex-none text-[var(--brand-1)]']) <span><b>{{ $kindNow->label() }}.</b> {{ $kindNow->hint() }}. Сравнивайте такие вклады между собой — с обычными по одной ставке их не сравнить.</span></p>
        @endif
    @endif

    <div class="dep-grid">
        <form x-ref="form" action="{{ route('deposits.index') }}" method="get" class="card dep-ask" data-reveal
              @change="changed()" @input.debounce.450ms="$event.target.matches('[data-live]') && changed()" @submit.prevent="changed()">
            <p class="ask-line">
                <label>Положу <span class="ask-sum"><input type="text" inputmode="numeric" name="amount" value="{{ number_format($filters->sum(), 0, ',', ' ') }}" size="9" aria-label="Сумма вклада"
                       x-ref="amount" :style="{ width: Math.max(3, $el.value.length * 0.6) + 'em' }" @focus="$el.select()" @change="setAmount($el.value)"></span></label>
                <span x-text="sign()">{{ $sym }}</span> <span x-text="termPhrase()">{{ $filters->term ? 'на '.($terms[$filters->term] ?? '') : 'на любой срок' }}</span>
            </p>
            <input type="range" class="range range-fill" min="{{ $def / 10 }}" max="{{ $def * 10 }}" step="{{ $def / 10 }}" value="{{ min($def * 10, max($def / 10, (int) $filters->sum())) }}" aria-label="Сумма вклада" x-cloak
                   :min="step()" :max="step() * 100" :step="step()" :value="amount" @input.stop="slide(+$event.target.value)" @change.stop="changed()" :style="'--f:' + fill() + '%'" data-skip>

            <fieldset>
                <legend class="sr-only">Срок вклада</legend>
                <div class="ask-terms">
                    @foreach ($terms as $m => $l)
                        <label><input type="radio" name="term" value="{{ $m }}" class="sr-only" x-model="term" @checked($filters->term === $m) @if ($m === $filters->termDefault) data-default @endif>{{ $l }}</label>
                    @endforeach
                    <label><input type="radio" name="term" value="{{ $filters->termDefault ? 'all' : '' }}" class="sr-only" x-model="term" @checked(! $filters->term) @if (! $filters->termDefault) data-default @endif>любой</label>
                </div>
            </fieldset>

            <fieldset class="flex flex-wrap gap-2">
                <legend class="sr-only">Условия</legend>
                @foreach (['replenish' => ['Пополнять', $filters->replenish], 'withdraw' => ['Снимать', $filters->withdraw], 'online' => ['Открыть онлайн', $filters->online]] as $name => [$l, $on])
                    <label class="check-pill ask-pill"><input type="checkbox" name="{{ $name }}" value="1" class="sr-only" @checked($on)>@include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4']){{ $l }}</label>
                @endforeach
            </fieldset>

            <details class="ask-more" @if ($extra) open @endif>
                <summary>@include('partials.icon', ['i' => 'filter', 'c' => 'w-4 h-4']) Ещё условия @if ($extra)<span class="chip !bg-[var(--ink)] !text-[var(--ink-text)]">{{ $extra }}</span>@endif @include('partials.icon', ['i' => 'down', 'c' => 'w-4 h-4 ask-more-i'])</summary>
                <div class="ask-more-in">
                <label class="relative block">
                    <span class="sr-only">Банк или название</span>
                    <span class="absolute left-3.5 top-1/2 -translate-y-1/2 faint">@include('partials.icon', ['i' => 'search', 'c' => 'w-4 h-4'])</span>
                    <input type="search" name="q" value="{{ $filters->q }}" placeholder="Банк или название" class="input !pl-10" data-live>
                </label>
                <fieldset class="space-y-2.5">
                    <legend class="label mb-2.5">Тип вклада</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (\App\Enums\DepositType::cases() as $t)
                            <label class="check-pill" title="{{ $t->hint() }}">
                                <input type="checkbox" name="type[]" value="{{ $t->value }}" class="sr-only" @checked($filters->hasType($t))>
                                {{ $t->label() }} <span class="count">{{ $typeCounts[$t->value] ?? 0 }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                @if (count($currencies) > 1)
                    <fieldset>
                        <legend class="label mb-2.5">Валюта</legend>
                        <div class="seg">
                            @foreach ($currencies as $cur)
                                <label><input type="radio" name="currency" value="{{ $cur }}" class="sr-only" @checked($filters->currency === $cur) @if ($cur === $filters->baseCurrency) data-default @endif>{{ $cur }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                {{-- A205 · проценты и досрочное изъятие --}}
                <fieldset>
                    <legend class="label mb-2.5">Проценты начисляют</legend>
                    <div class="seg">
                        <label><input type="radio" name="interest" value="" class="sr-only" @checked(! $filters->interest) data-default>Все</label>
                        @foreach (['daily' => 'Каждый день', 'monthly' => 'Ежемес.', 'end' => 'В конце'] as $v => $l)
                            <label class="whitespace-nowrap"><input type="radio" name="interest" value="{{ $v }}" class="sr-only" @checked($filters->interest === $v)>{{ $l }}</label>
                        @endforeach
                    </div>
                    <label class="switch mt-2">Капитализация — на вклад<input type="checkbox" name="cap" value="1" class="sr-only" @checked($filters->capitalized)><i></i></label>
                    <label class="switch" title="Досрочно можно забрать без штрафной комиссии — теряется максимум доход">Без штрафа за досрочное<input type="checkbox" name="nopenalty" value="1" class="sr-only" @checked($filters->noPenalty)><i></i></label>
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
                                    <span class="text-xs faint tabular">{{ $b->offers_count }}</span>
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

            <input type="hidden" name="kind" value="{{ $filters->query()['kind'] ?? 'standard' }}">
            <input type="hidden" name="sort" value="{{ $filters->sort }}" x-ref="sort">
            <noscript><button type="submit" class="btn btn-primary">Показать</button></noscript>
            <a href="{{ route('deposits.index') }}" class="ask-reset" @click.prevent="reset()" @if (! $filters->activeCount()) x-show="touched" x-cloak @endif>Сбросить всё</a>
        </form>

        {{-- «Больше всего принесёт» и список: ячейки той же сетки (display: contents) --}}
        <div id="deposit-results" class="dep-results" :class="loading && 'is-busy'">
            @include('deposits._results')
        </div>
    </div>
</div>
@endsection
