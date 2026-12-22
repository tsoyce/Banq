{{-- A84 · Страница кредита: ключевые цифры, «Оценка Banq» с разбивкой, калькулятор с графиком по годам, условия и требования,
     рейтинги банка, другие программы банка, похожие в других банках. --}}
@php
    $bank = $loan->bank;
    $sign = $loan->sign();
    $pct = fn ($v) => $v === null ? null : rate_format($v);
    $features = config('banq.loans.features');
    $aud = $loan->audience->value === 'personal' ? null : $loan->audience->value;
    $conditions = array_filter([
        'Ставка и стоимость' => [
            ['Ставка', $loan->rate_from !== null || $loan->rate_to !== null ? $loan->rateLabel().' годовых' : null],
            ['ГЭСВ', $loan->effective_rate_from !== null || $loan->effective_rate_to !== null ? $loan->effectiveLabel() : null],
            ['Комиссия за выдачу', $loan->issue_fee !== null ? ((float) $loan->issue_fee ? percent_format($loan->issue_fee).' суммы' : 'нет') : null],
            ['Прочие комиссии', $loan->fee_note],
            ['Страховка', $loan->insurance],
        ],
        'Сумма и срок' => [
            ['Сумма', $loan->amount_min !== null || $loan->amount_max !== null ? $loan->amountLabel() : null],
            ['Срок', $loan->term_min || $loan->term_max ? $loan->termLabel() : null],
            ['Валюта', $loan->currencies ? implode(', ', $loan->currencies) : null],
            ['Погашение', \App\Models\Loan::REPAYMENT[$loan->repayment] ?? null],
            ['Досрочно', $loan->early_repayment],
        ],
        'Требования' => [
            ['Залог', \App\Models\Loan::COLLATERAL[$loan->collateral] ?? null],
            ['Что в залог', $loan->collateral_note],
            ['Первоначальный взнос', $loan->down_payment !== null ? 'от '.percent_format($loan->down_payment) : null],
            ['Справка о доходе', $loan->income_proof ? 'нужна' : 'не нужна'],
            ['Поручитель', $loan->guarantor ? 'нужен' : null],
            ['Возраст', $loan->age_from || $loan->age_to ? trim(($loan->age_from ? 'от '.$loan->age_from : '').' '.($loan->age_to ? 'до '.$loan->age_to : '')).' лет' : null],
        ],
        'Оформление' => [
            ['Онлайн', $loan->online ? 'заявка и выдача онлайн' : 'в отделении'],
            ['Решение', $loan->decision_time],
            ['Программа', $loan->program],
        ],
    ], fn ($rows) => collect($rows)->contains(fn ($r) => $r[1] !== null && $r[1] !== ''));
    foreach ((array) $loan->conditions as $k => $v) { $conditions['Прочее'][] = [$k, is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE)]; }
    $calcOpts = ['amount' => $calc['amount'], 'months' => $calc['term'], 'rate' => $loan->baseRate() ?? 0, 'method' => $loan->repayment === 'differentiated' ? 'differentiated' : 'annuity',
        'min' => (float) $loan->amount_min, 'max' => (float) $loan->amount_max, 'tmin' => $loan->term_min ?: 1, 'tmax' => $loan->term_max ?: 360];
    $tmax = $loan->term_max ?: 360;
    $amax = (float) ($loan->amount_max ?: max($calc['amount'] * 4, 1_000_000));
@endphp
@extends('layouts.app', [
    'canonical' => route('loans.show', $loan), // A597
    'title' => $loan->name.' — '.$bank->displayName(),
    'description' => $loan->kind->label().' кредит «'.$loan->name.'» от '.$bank->displayName().': ставка '.$loan->rateLabel().', сумма '.$loan->amountLabel().', срок '.$loan->termLabel().'. Калькулятор платежа и переплаты.',
])

@section('content')
<div class="space-y-5">
    @php
        $crumbs = $fromBank
            ? [['Банки', route('banks.index')], [$bank->displayName(), route('banks.show', $bank)]]
            : [['Кредиты', route('loans.index')], [$loan->audience->label(), route('loans.index', array_filter(['audience' => $loan->audience->value]))],
               [$loan->kind->plural(), route('loans.index', array_filter(['kind' => [$loan->kind->value], 'audience' => $aud]))]];
    @endphp
    <nav class="text-sm muted flex items-center gap-2 px-1 flex-wrap" aria-label="Навигация">
        <a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span>
        @foreach ($crumbs as [$crumbLabel, $crumbUrl])
            <a href="{{ $crumbUrl }}" class="hover:text-[var(--text)]">{{ $crumbLabel }}</a><span class="faint">/</span>
        @endforeach
        <span class="text-[var(--text)] font-medium truncate max-w-[16rem]" aria-current="page">{{ $loan->name }}</span>
    </nav>
    <div class="flex flex-wrap gap-2 px-1 -mt-2">
        <a href="{{ route('banks.show', $bank) }}" class="pill !py-1.5 !text-sm">@include('partials.icon', ['i' => 'arrow', 'c' => 'w-3.5 h-3.5 rotate-180']) {{ $bank->markHtml('!w-5 !h-5 !text-[0.38rem]') }} {{ $bank->displayName() }}</a>
        <a href="{{ route('loans.index', array_filter(['audience' => $aud, 'kind' => [$loan->kind->value]])) }}" class="pill !py-1.5 !text-sm">@include('partials.icon', ['i' => $loan->kind->icon(), 'c' => 'w-3.5 h-3.5']) Все: {{ mb_strtolower($loan->kind->plural()) }} {{ $loan->audience->forWhom() }}</a>
    </div>

    <section class="grid lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)] gap-5">
        <div class="card p-7 md:p-9 flex flex-col justify-between gap-8" data-reveal>
            <a href="{{ route('banks.show', $bank) }}" class="flex items-center gap-4 group w-fit">
                {{ $bank->markHtml('!w-14 !h-14 !text-[0.8rem]') }}
                <span>
                    <span class="font-semibold block group-hover:underline underline-offset-4">{{ $bank->displayName() }}</span>
                    <span class="text-sm muted">{{ $siblings->count() + 1 }} {{ plural($siblings->count() + 1, 'кредитная программа', 'кредитные программы', 'кредитных программ') }} банка в каталоге</span>
                </span>
            </a>
            <div>
                <div class="flex flex-wrap gap-2 mb-4">
                    <span class="chip">@include('partials.icon', ['i' => $loan->audience->icon(), 'c' => 'w-3.5 h-3.5']) {{ $loan->audience->label() }}</span>
                    <span class="chip">@include('partials.icon', ['i' => $loan->kind->icon(), 'c' => 'w-3.5 h-3.5']) {{ $loan->kind->label() }}</span>
                    <span class="chip">{{ \App\Models\Loan::COLLATERAL[$loan->collateral] ?? '' }}</span>
                    @if ($loan->program)<span class="chip">{{ $loan->program }}</span>@endif
                    @include('reviews._badge', ['target' => $loan]){{-- A94 --}}
                </div>
                <h1 class="font-display font-bold text-4xl sm:text-5xl leading-[1.04]">{{ $loan->name }}</h1>
                <p class="muted mt-4 max-w-2xl">{{ $loan->description ?: $loan->kind->hint().'.' }}</p>
            </div>
            <div class="cells cols-3 plate rounded-2xl">
                @foreach ($loan->keyFigures() as [$label, $value, $hi])
                    <div><p class="cell-label">{{ $label }}</p><p class="font-display font-bold text-base sm:text-[1.6rem] leading-tight tabular mt-1 break-words {{ $hi ? 'text-grad' : '' }}">{{ $value }}</p></div>
                @endforeach
            </div>
            <div class="act-row flex flex-wrap items-center gap-2">{{-- A396 --}}
                @include('partials.compare-toggle', ['type' => 'loans', 'item' => $loan, 'wide' => true])
                @include('partials.fav', ['type' => 'loan', 'id' => $loan->id, 'on' => auth()->user()?->hasFavorite($loan), 'wide' => true])
                @if ($loan->source_url || $bank->website)
                    <a href="{{ $loan->source_url ?: $bank->website }}" target="_blank" rel="noopener nofollow" class="btn btn-outline" title="Оформить на сайте банка" aria-label="Оформить на сайте банка"><span class="lbl">Оформить на сайте банка</span> @include('partials.icon', ['i' => 'external', 'c' => 'w-4 h-4'])</a>
                @endif
            </div>
        </div>

        <div class="card card-ink p-7 md:p-9 flex flex-col justify-between gap-8 overflow-hidden relative" data-reveal style="--d:.06s">
            <div class="absolute inset-0 opacity-60 pointer-events-none" style="background: radial-gradient(60% 60% at 70% 30%, color-mix(in oklab, {{ $loan->accent() }} 55%, transparent), transparent 70%)" aria-hidden="true"></div>
            <div class="relative">
                <span class="text-sm font-semibold opacity-70">Ставка {{ $loan->rate_from !== null ? 'от' : '' }}</span>
                <p class="font-display font-semibold tabular leading-none text-[3.5rem] sm:text-7xl mt-3">
                    @if ($loan->baseRate() !== null)<span x-data x-count="{{ number_format($loan->baseRate(), 2, '.', '') }}">{{ number_format($loan->baseRate(), 2, ',', '') }}</span><span class="text-[0.4em] align-top opacity-60">%</span>@else—@endif
                </p>
                <p class="text-sm opacity-60 mt-2">@if ($loan->effective_rate_from !== null || $loan->effective_rate_to !== null)ГЭСВ {{ $loan->effectiveLabel() }} — полная стоимость с комиссиями @else годовых, номинальная @endif</p>
            </div>
            <div class="relative flex items-center gap-5">
                @include('partials.gauge', ['score' => $offer->score, 'color' => 'var(--ok)', 'size' => 112, 'sub' => 'из 5'])
                <div class="min-w-0">
                    <p class="font-semibold">@if ($rank)<span class="text-grad font-display text-2xl">{{ $rank }}</span> место из {{ $peers }}@else Оценка Banq @endif</p>
                    <p class="text-sm opacity-60 mt-1">среди {{ $loan->kind->genitivePlural() }} {{ $loan->audience->forWhom() }} {{ country()?->genitive() }}</p>{{-- A522 --}}
                    <a href="#score" class="text-sm font-semibold mt-2 inline-flex items-center gap-1 opacity-80 hover:opacity-100">Как считаем @include('partials.icon', ['i' => 'arrow', 'c' => 'w-3.5 h-3.5'])</a>
                </div>
            </div>
        </div>
    </section>

    {{-- Калькулятор: сумма, срок, ставка, схема → платёж, переплата, график по годам --}}
    @if ($loan->baseRate() !== null)
    <section id="calc" class="card p-6 md:p-8 scroll-mt-24" x-data="loanCalc(@js($calcOpts))" data-reveal>
        <p class="kicker mb-1"><b>01</b> / калькулятор</p>
        <h2 class="font-display font-bold text-2xl">Платёж и переплата</h2>
        <div class="grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] gap-6 lg:gap-10 mt-6">
            <div class="space-y-6">
                <label class="block">
                    <span class="flex justify-between items-baseline gap-3 mb-2"><span class="label">Сумма</span>
                        <input type="text" inputmode="numeric" class="input !w-44 !py-1.5 text-right tabular font-semibold" :value="amount.toLocaleString('ru-RU')" @change="setAmount($event)" aria-label="Сумма"></span>
                    <input type="range" class="range" min="{{ (int) ($loan->amount_min ?? 0) }}" max="{{ (int) $amax }}" step="{{ max(1000, (int) round($amax / 200, -3)) }}" x-model.number="amount">
                    <span class="flex justify-between text-xs faint mt-1.5 tabular"><span>{{ money_short((float) ($loan->amount_min ?? 0), $sign) }}</span><span>{{ money_short($amax, $sign) }}</span></span>
                </label>
                <label class="block">
                    <span class="flex justify-between items-baseline gap-3 mb-2"><span class="label">Срок</span><b class="tabular" x-text="years(months)"></b></span>
                    <input type="range" class="range" min="{{ $loan->term_min ?: 1 }}" max="{{ $tmax }}" step="1" x-model.number="months">
                    <span class="flex justify-between text-xs faint mt-1.5"><span>{{ \App\Models\Loan::months($loan->term_min ?: 1) }}</span><span>{{ \App\Models\Loan::months($tmax) }}</span></span>
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block"><span class="label mb-2 block">Ставка, % годовых</span>
                        <input type="number" step="0.1" min="0" max="200" class="input tabular font-semibold" x-model.number="rate"></label>
                    <fieldset><legend class="label mb-2">Схема</legend>
                        <div class="seg">
                            <label><input type="radio" class="sr-only" value="annuity" x-model="method">Равными</label>
                            <label><input type="radio" class="sr-only" value="differentiated" x-model="method">Убывающими</label>
                        </div>
                    </fieldset>
                </div>
                <p class="text-sm text-[var(--warn)]" x-show="!fits" x-cloak>Сумма или срок вне условий программы: {{ $loan->amountLabel() }}, {{ $loan->termLabel() }}.</p>
            </div>

            <div class="space-y-5">
                <div class="grid grid-cols-2 gap-3">
                    <div class="card-ink rounded-2xl p-5">
                        <p class="text-sm opacity-70" x-text="method === 'annuity' ? 'Платёж в месяц' : 'Первый платёж'">Платёж в месяц</p>
                        <p class="font-display font-semibold text-3xl sm:text-4xl tabular mt-2 leading-none" x-text="money(calc.first)">{{ money_format($loan->payment($calc['amount'], $calc['term']), $sign) }}</p>
                        <p class="text-xs opacity-60 mt-2" x-show="method !== 'annuity'" x-cloak x-text="'последний ' + money(calc.last)"></p>
                    </div>
                    <div class="plate rounded-2xl p-5">
                        <p class="text-sm muted">Переплата</p>
                        <p class="font-display font-semibold text-3xl sm:text-4xl tabular mt-2 leading-none" x-text="money(calc.interest)">—</p>
                        <p class="text-xs muted mt-2" x-text="'всего вернёте ' + money(calc.total)"></p>
                    </div>
                </div>
                <div>
                    <div class="loan-split" role="img" :aria-label="'Проценты — ' + share + '% от всех выплат'"><i :style="`width: ${100 - share}%`"></i><b :style="`width: ${share}%`"></b></div>
                    <div class="flex justify-between text-xs muted mt-2"><span>● основной долг <b class="tabular" x-text="money(amount)"></b></span><span>проценты <b class="tabular" x-text="share + '%'"></b></span></div>
                </div>
                <div class="overflow-x-auto -mx-1">
                    <table class="table text-sm">
                        <thead><tr><th>Год</th><th class="text-right">Основной долг</th><th class="text-right">Проценты</th><th class="text-right">Остаток</th></tr></thead>
                        <tbody>
                            <template x-for="y in (showAll ? calc.years : calc.years.slice(0, 5))" :key="y.year">
                                <tr><td x-text="y.year"></td><td class="text-right tabular" x-text="money(y.principal)"></td><td class="text-right tabular" x-text="money(y.interest)"></td><td class="text-right tabular" x-text="money(y.balance)"></td></tr>
                            </template>
                        </tbody>
                    </table>
                    <button type="button" class="text-sm font-semibold muted hover:text-[var(--text)] mt-2 px-1" x-show="calc.years.length > 5" @click="showAll = !showAll" x-text="showAll ? 'Свернуть' : 'Весь график — ' + calc.years.length + ' лет'"></button>
                </div>
                <p class="text-xs faint">Расчёт без страховок и комиссий. Банк может назначить ставку выше «от» — по доходу, кредитной истории и залогу.</p>
            </div>
        </div>
    </section>
    @endif

    <div class="grid lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] gap-5 items-start">
        <div class="space-y-5 min-w-0">
            <section class="card p-6 md:p-7" data-reveal>
                <p class="kicker mb-1"><b>02</b> / условия</p>
                <h2 class="font-display font-bold text-2xl">Условия и требования</h2>
                <div class="grid sm:grid-cols-2 gap-x-8 gap-y-6 mt-6">
                    @foreach ($conditions as $group => $rows)
                        <div>
                            <p class="label mb-2">{{ $group }}</p>
                            <dl class="divide-y divide-[var(--line)]">
                                @foreach ($rows as [$k, $v])
                                    @continue($v === null || $v === '')
                                    <div class="flex justify-between gap-4 py-2 text-sm"><dt class="muted">{{ $k }}</dt><dd class="font-semibold text-right">{{ $v }}</dd></div>
                                @endforeach
                            </dl>
                        </div>
                    @endforeach
                </div>
                @if ($loan->features)
                    <div class="flex flex-wrap gap-2 mt-7 pt-6 border-t border-[var(--line)]">
                        @foreach ($loan->features as $f)<span class="chip">@include('partials.icon', ['i' => 'check', 'c' => 'w-3.5 h-3.5 text-[var(--ok)]']) {{ $features[$f] ?? $f }}</span>@endforeach
                    </div>
                @endif
            </section>
        </div>

        <aside class="space-y-5 min-w-0">
            <section id="score" class="card p-6 scroll-mt-24" data-reveal>
                <p class="kicker mb-1">методика</p>
                <h2 class="font-display font-bold text-xl">Из чего оценка {{ score_format($offer->score) }}</h2>
                <div class="grid gap-4 mt-5">
                    @foreach ($offer->parts as $part)
                        <div>
                            <div class="flex justify-between text-sm mb-1.5"><span class="font-semibold">{{ $part['label'] }}</span><span class="muted tabular">{{ round($part['weight'] * 100) }}% веса · {{ round($part['value'] * 100) }}/100</span></div>
                            <div class="score-bar"><i style="--v: {{ $part['value'] }}"></i></div>
                        </div>
                    @endforeach
                </div>
                <p class="text-xs faint mt-5">Каждый критерий — доля от лучшего значения среди {{ $loan->kind->genitivePlural() }} {{ country()?->genitive() }}: ставка и ГЭСВ — чем ниже, тем лучше; сумма и срок — чем больше; простота — без залога, без справок, онлайн, без поручителя, досрочно без штрафа. Оценка = 1 + 4 × взвешенная сумма.</p>
            </section>

            @if ($offer->bankScore)
                <section class="card p-6" data-reveal>
                    <p class="kicker mb-1">банк</p>
                    <h2 class="font-display font-bold text-xl">Рейтинги {{ $bank->displayName() }}</h2>
                    <div class="grid grid-cols-3 gap-2 mt-5 text-center">
                        @foreach (\App\Enums\RatingKind::cases() as $k)
                            <a href="{{ route('ratings', ['by' => $k->value]) }}" class="grid justify-items-center gap-1 rounded-2xl py-2 hover:bg-[var(--card-2)] transition">
                                @include('partials.gauge', ['score' => $offer->bankScore->score($k), 'color' => $k->color(), 'size' => 78, 'sub' => $offer->bankScore->rank($k) ? $offer->bankScore->rank($k).' место' : '—'])
                                <span class="text-xs font-semibold muted">{{ $k->label() }}</span>
                            </a>
                        @endforeach
                    </div>
                    <a href="{{ route('banks.show', $bank) }}" class="btn btn-ghost w-full mt-4">Страница банка и отзывы @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>
                </section>
            @endif

            @if ($siblings->isNotEmpty())
                <section class="card p-6" data-reveal>
                    <h2 class="font-display font-bold text-xl">Ещё кредиты {{ $bank->displayName() }}</h2>
                    <div class="grid gap-2 mt-4">
                        @foreach ($siblings->take(6) as $s)
                            <a href="{{ route('loans.show', $s) }}" class="list-row !px-2 !py-2 rounded-xl hover:bg-[var(--card-2)] transition">
                                <span class="icon-tile !w-9 !h-9">@include('partials.icon', ['i' => $s->kind->icon(), 'c' => 'w-4 h-4'])</span>
                                <span class="flex-1 min-w-0"><span class="font-semibold block truncate text-sm">{{ $s->name }}</span><span class="text-xs muted">{{ $s->kind->label() }} · {{ $s->rateLabel() }}</span></span>
                                @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4 faint'])
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
            @include('ratings._author_places', ['about' => $loan]) {{-- A302 --}}
            @include('blog._about', ['about' => $loan, 'title' => 'О кредите в журнале']) {{-- A87 --}}
        </aside>
    </div>

    @include('reviews._block', ['target' => $loan]){{-- A94 · народный рейтинг кредита --}}

    @if ($similar->isNotEmpty())
        <section class="space-y-3" data-reveal>
            <div class="flex items-end justify-between gap-3 px-1">
                <h2 class="font-display font-bold text-2xl">Похожие программы в других банках</h2>
                <a href="{{ route('loans.index', array_filter(['kind' => [$loan->kind->value], 'audience' => $aud])) }}" class="text-sm font-semibold muted hover:text-[var(--text)] whitespace-nowrap">Все →</a>
            </div>
            <div class="grid gap-3">
                @php $simTerm = $calc['term']; @endphp
                @foreach ($similar as $i => $o)@include('loans._offer', ['o' => $o->withCalc($calc['amount'], $simTerm), 'i' => $i, 'term' => $simTerm])@endforeach
            </div>
        </section>
    @endif
</div>
@endsection
