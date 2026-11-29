{{-- A84 · Каталог кредитов: шапка с вкладками «Физлицам / Бизнесу» и видами, калькулятор суммы и срока над списком,
     фильтры слева, список справа (fetch без перезагрузки, общий catalogFilters). --}}
@php
    $aud = $filters->audienceParam();
    $kindQ = array_map(fn ($k) => $k->value, $filters->kinds);
    $isBiz = $filters->audience === \App\Enums\CardAudience::Business;
    $kindTitle = $filters->kind() ? $filters->kind()->plural() : 'Кредиты';
    $sign = currency_symbol($filters->currency);
    $terms = [3, 6, 12, 18, 24, 36, 48, 60, 84, 120, 180, 240, 300];
@endphp
@extends('layouts.app', ['title' => $kindTitle.($filters->audience ? ' '.$filters->audience->forWhom() : '').' — банки '.(country()?->genitive() ?? ''), 'description' => 'Кредиты банков '.(country()?->genitive() ?? '').': потребительские, ипотека, автокредиты, рефинансирование и кредиты для бизнеса. Ставка, ГЭСВ, платёж и переплата — сразу под вашу сумму и срок.'])

@section('content')
@php $catalogEmpty = ! array_sum($audienceCounts) && ! $filters->activeCount(); @endphp
<div x-data="loanFilters" class="space-y-5">

    <section class="grid grid-cols-2 md:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] gap-3 sm:gap-5">
        <div class="card p-7 flex flex-col justify-between gap-6 relative overflow-hidden col-span-2 md:col-span-1" data-reveal>
            <nav class="text-sm muted flex items-center gap-2"><a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span>
                @if ($filters->kind())<a href="{{ route('loans.index', array_filter(['audience' => $aud])) }}" class="hover:text-[var(--text)]">Кредиты</a><span class="faint">/</span><span>{{ $filters->kind()->plural() }}</span>@else<span>Кредиты</span>@endif
            </nav>
            <div>
                <h1 class="font-display font-bold text-4xl sm:text-[2.75rem] leading-[1.05]">{{ $kindTitle }} @if ($filters->audience){{ $filters->audience->forWhom() }} @endif<span class="text-grad">банков {{ country()?->genitive() }}</span></h1>
                <p class="muted mt-3">{{ $filters->kind() ? $filters->kind()->hint().'.' : ($isBiz ? 'Оборотные и инвестиционные кредиты, овердрафты, ипотека и авто для юрлиц и ИП.' : 'Наличными, ипотека, авто, рефинансирование и под залог.') }} Платёж и переплата считаются сразу под вашу сумму и срок; «Оценка Banq» — из данных, относительно рынка.</p>
                <nav class="aud-tabs mt-5" aria-label="Для кого">
                    @foreach (\App\Enums\CardAudience::cases() as $a)
                        <a href="{{ route('loans.index', array_filter(['audience' => $filters->audienceParam($a)])) }}" @class(['is-active' => $filters->audience === $a])
                           title="{{ $a === \App\Enums\CardAudience::Business ? 'Юрлицам и ИП: оборот, инвестиции, овердрафт' : 'Наличные, ипотека, авто, рефинансирование' }}"
                           @if ($filters->audience === $a) aria-current="page" @endif>@include('partials.icon', ['i' => $a->icon(), 'c' => 'w-4 h-4']) {{ $a->label() }} <span class="count">{{ $audienceCounts[$a->value] ?? 0 }}</span></a>
                    @endforeach
                    <a href="{{ route('loans.index', ['audience' => 'all']) }}" @class(['is-active' => $filters->audience === null])>Все <span class="count">{{ array_sum($audienceCounts) }}</span></a>
                </nav>
                <div class="flex flex-wrap gap-2 mt-3">
                    <a href="{{ route('loans.index', array_filter(['audience' => $aud])) }}" class="pill {{ ! $filters->kinds ? 'is-active' : '' }}">Все виды <span class="faint tabular">{{ array_sum($kindCounts) }}</span></a>
                    @foreach ($kinds as $k)
                        @continue(! ($kindCounts[$k->value] ?? 0) && ! $filters->hasKind($k))
                        <a href="{{ route('loans.index', array_filter(['kind' => [$k->value], 'audience' => $aud])) }}" class="pill {{ $filters->kinds === [$k] ? 'is-active' : '' }}">@include('partials.icon', ['i' => $k->icon(), 'c' => 'w-4 h-4 text-[var(--ok)]']) {{ $k->plural() }} <span class="faint tabular">{{ $kindCounts[$k->value] ?? 0 }}</span></a>
                    @endforeach
                </div>
            </div>
        </div>
        @if ($catalogEmpty)
            @include('partials.catalog-soon', [
                'class' => 'col-span-2 md:col-span-1',
                'title' => 'Кредиты банков скоро будут здесь',
                'text' => 'Собираем кредитные программы: ставки, ГЭСВ, суммы, сроки и требования — с честным расчётом платежа.',
                'items' => [['percent', 'Ставка и ГЭСВ', 'номинальная и полная'], ['calc', 'Платёж', 'и переплата под вашу сумму'], ['home', 'Ипотека', 'и госпрограммы'], ['layers', 'Бизнесу', 'оборот, инвестиции, овердрафт']],
                'links' => [['Вклады', route('deposits.index'), 'piggy'], ['Кредитные карты', route('cards.index', ['kind' => ['credit']]), 'card']],
            ])
        @else
            <div class="col-span-2 md:col-span-1 grid grid-cols-2 md:grid-cols-1 gap-3 sm:gap-5 min-w-0">
                <div class="card card-ink p-5 sm:p-7 flex flex-col justify-between gap-4 min-w-0" data-reveal style="--d:.05s">
                    <span class="text-sm font-semibold opacity-70">Ставка от</span>
                    @php $best = $stats['best']; @endphp
                    <p class="font-display font-semibold tabular leading-none text-[2.6rem] sm:text-6xl">
                        @if ($best)<span x-data x-count="{{ number_format($best->baseRate(), 2, '.', '') }}">{{ number_format($best->baseRate(), 2, ',', '') }}</span><span class="text-[0.45em] align-top opacity-60">%</span>@else—@endif
                    </p>
                    <p class="text-sm opacity-60 truncate">{{ $best ? $best->bank->displayName().' · '.$best->name : 'нет данных' }}</p>
                </div>
                <div class="card card-soft p-5 sm:p-7 flex flex-col justify-between gap-4 min-w-0" data-reveal style="--d:.1s">
                    <span class="text-sm font-semibold muted">В каталоге</span>
                    <p class="font-display font-semibold tabular leading-none text-[2.6rem] sm:text-6xl"><span x-data x-count="{{ $stats['count'] }}">{{ $stats['count'] }}</span></p>
                    <p class="text-sm muted">{{ plural($stats['count'], 'программа', 'программы', 'программ') }} · {{ $stats['banks'] }} {{ plural($stats['banks'], 'банк', 'банка', 'банков') }}@if ($stats['unsecured']) · {{ $stats['unsecured'] }} без залога@endif</p>
                </div>
            </div>
        @endif
    </section>

    @unless ($catalogEmpty)
    {{-- Калькулятор каталога: сумма и срок → платёж и переплата в каждой строке. Поля — часть формы фильтров (атрибут form). --}}
    <section class="card loan-calc-bar" data-reveal aria-label="Калькулятор">
        <label class="qs-field">
            <span class="qs-label">Сумма кредита</span>
            <input form="loan-form" type="text" inputmode="numeric" name="amount" class="input tabular font-semibold" data-live
                   value="{{ $filters->amount ? number_format($filters->amount, 0, ',', ' ') : '' }}" placeholder="{{ number_format($calcAmount, 0, ',', ' ') }} {{ $sign }}"
                   @input.debounce.450ms="changed()" @blur="$el.value = parseMoney($el.value) ? parseMoney($el.value).toLocaleString('ru-RU') : ''">
        </label>
        <label class="qs-field">
            <span class="qs-label">Срок</span>
            <select form="loan-form" name="term" class="input font-semibold" @change="changed()">
                <option value="">{{ \App\Models\Loan::months($calcTerm) }} · любой</option>
                @foreach ($terms as $t)<option value="{{ $t }}" @selected($filters->term === $t)>{{ \App\Models\Loan::months($t) }}</option>@endforeach
            </select>
        </label>
        <div class="loan-calc-note">
            @if ($filters->explicitCalc())
                <p class="text-sm"><b>Показаны программы под ваши условия.</b> <span class="muted">Платёж — аннуитет по ставке «от».</span></p>
            @else
                <p class="text-sm muted">Введите сумму и срок — покажем только подходящие программы. Сейчас платёж посчитан для {{ money_short($calcAmount, $sign) }} на {{ \App\Models\Loan::months($calcTerm) }}.</p>
            @endif
        </div>
    </section>

    <div class="grid lg:grid-cols-[290px_minmax(0,1fr)] gap-5 items-start">
        <aside class="lg:sticky lg:top-[88px]">
            <button type="button" class="btn btn-ghost w-full lg:!hidden mb-3" @click="open = !open">
                @include('partials.icon', ['i' => 'filter', 'c' => 'w-4 h-4']) Фильтры
                @if ($filters->activeCount())<span class="chip !bg-[var(--ink)] !text-[var(--ink-text)]">{{ $filters->activeCount() }}</span>@endif
            </button>
            <form id="loan-form" x-ref="form" action="{{ route('loans.index') }}" method="get" class="card p-5 space-y-6 lg:!block" :class="open ? 'block' : 'hidden'"
                  @change="changed()" @input.debounce.450ms="$event.target.matches('[data-live]') && changed()" @submit.prevent="changed()">
                <label class="relative block">
                    <span class="absolute left-3.5 top-1/2 -translate-y-1/2 faint">@include('partials.icon', ['i' => 'search', 'c' => 'w-4 h-4'])</span>
                    <input type="search" name="q" value="{{ $filters->q }}" placeholder="Банк, программа" class="input !pl-10" data-live>
                </label>

                <fieldset>
                    <legend class="label mb-2.5">Вид кредита</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($kinds as $k)
                            @continue(! ($kindCounts[$k->value] ?? 0) && ! $filters->hasKind($k))
                            <label class="check-pill" title="{{ $k->hint() }}">
                                <input type="checkbox" name="kind[]" value="{{ $k->value }}" class="sr-only" @checked($filters->hasKind($k))>
                                {{ $k->label() }} <span class="count">{{ $kindCounts[$k->value] ?? 0 }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="space-y-1">
                    <legend class="label mb-1.5">Условия</legend>
                    <label class="switch">Без залога<input type="checkbox" name="nocollateral" value="1" class="sr-only" @checked($filters->noCollateral)><i></i></label>
                    <label class="switch">Без справки о доходе<input type="checkbox" name="noincome" value="1" class="sr-only" @checked($filters->noIncome)><i></i></label>
                    <label class="switch">Оформить онлайн<input type="checkbox" name="online" value="1" class="sr-only" @checked($filters->online)><i></i></label>
                    <label class="switch">Госпрограмма<input type="checkbox" name="program" value="1" class="sr-only" @checked($filters->program)><i></i></label>
                </fieldset>

                <fieldset>
                    <legend class="label mb-2.5">Особенности</legend>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach (array_slice(config('banq.loans.features'), 0, 10, true) as $key => $label)
                            <label class="check-pill !text-[0.8rem] !py-1.5"><input type="checkbox" name="feature[]" value="{{ $key }}" class="sr-only" @checked(in_array($key, $filters->features, true))>{{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>

                @if (count($currencies) > 1)
                    <fieldset>
                        <legend class="label mb-2.5">Валюта</legend>
                        <div class="seg flex-wrap">
                            <label><input type="radio" name="currency" value="" class="sr-only" @checked(! $filters->currency) data-default>Любая</label>
                            @foreach ($currencies as $cur)
                                <label><input type="radio" name="currency" value="{{ $cur }}" class="sr-only" @checked($filters->currency === $cur)>{{ $cur }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                @if ($banks->isNotEmpty())
                    <fieldset x-data="{ all: false }">
                        <legend class="label mb-2.5">Банк</legend>
                        <div class="grid gap-0.5">
                            @foreach ($banks as $i => $b)
                                <label class="flex items-center gap-3 rounded-xl px-1.5 py-1.5 cursor-pointer hover:bg-[var(--card-2)] transition" @if ($i >= 6 && ! in_array($b->slug, $filters->banks, true)) x-show="all" x-cloak @endif>
                                    <input type="checkbox" name="bank[]" value="{{ $b->slug }}" class="w-4 h-4 accent-[var(--ink)]" @checked(in_array($b->slug, $filters->banks, true))>
                                    <span class="bank-mark !w-6 !h-6 !text-[0.42rem]" style="--c: {{ $b->brand_color ?? 'var(--brand-1)' }}">{{ $b->mark() }}</span>
                                    <span class="text-sm font-medium flex-1 truncate">{{ $b->displayName() }}</span>
                                    <span class="text-xs faint tabular">{{ $b->loans_here }}</span>
                                </label>
                            @endforeach
                        </div>
                        @if ($banks->count() > 6)
                            <button type="button" class="text-sm font-semibold mt-2 px-1.5 muted hover:text-[var(--text)]" @click="all = !all" x-text="all ? 'Свернуть' : 'Все банки ({{ $banks->count() }})'">Все банки</button>
                        @endif
                    </fieldset>
                @endif

                <input type="hidden" name="sort" value="{{ $filters->sort }}" x-ref="sort">
                @if ($aud)<input type="hidden" name="audience" value="{{ $aud }}">@endif
                <div class="flex gap-2 pt-1">
                    <button type="submit" class="btn btn-primary flex-1">Показать</button>
                    <a href="{{ route('loans.index', array_filter(['audience' => $aud])) }}" class="btn btn-ghost" @click.prevent="reset()">Сбросить</a>
                </div>
            </form>
        </aside>

        <div id="loan-results" class="min-w-0" :class="loading && 'is-loading'">
            @include('loans._results')
        </div>
    </div>
    @endunless
</div>
@endsection
