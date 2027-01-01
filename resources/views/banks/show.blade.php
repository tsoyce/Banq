{{-- A18 · Страница банка: о банке, лучшая ставка, три рейтинга, все вклады, разбор объективного, отзывы. --}}
@php
    use App\Enums\RatingKind;
    $color = $bank->brand_color ?? 'var(--brand-1)';
    $best = $stats['best'];
    $bestOffer = $offers->first();
    $people = $score?->people;
@endphp
@extends('layouts.app', [
    'canonical' => route('banks.show', $bank), // A597
    'title' => $bank->displayName().' — вклады, рейтинг и отзывы',
    'description' => $bank->displayName().': '.($best ? 'вклады до '.rate_format($best->rate).', ' : '').'объективный рейтинг '.score_format($score?->score(RatingKind::Objective)).' из 5'.($people ? ', народный '.score_format($people['score']).' по '.$people['count'].' '.plural($people['count'], 'отзыву', 'отзывам', 'отзывам') : '').'.',
])

@section('content')
<div class="space-y-6">
    <nav class="text-sm muted flex items-center gap-2 px-1 flex-wrap">
        <a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span>
        <a href="{{ route('banks.index') }}" class="hover:text-[var(--text)]">Банки</a><span class="faint">/</span>
        <span class="text-[var(--text)]">{{ $bank->displayName() }}</span>
    </nav>

    {{-- Бенто: о банке + лучшая ставка --}}
    <section class="grid grid-cols-6 gap-4 lg:gap-6">
        {{-- A620 · шапка в цвете банка: его код линиями во всю карточку --}}
        <div class="bank-head col-span-6 lg:col-span-4" style="--c: {{ $bank->brand_color ?: '#8b5cf6' }}" data-reveal>
            <canvas data-lines="t:{{ $bank->mark() }}" data-s="11" data-z="1.35" data-x="0.78" aria-hidden="true"></canvas>
            <div class="bank-head-text flex items-start gap-4">
                @if ($bank->logo){{ $bank->markHtml('!w-14 !h-14 !text-[0.8rem]') }}@endif{{-- A241 · загруженный логотип --}}
                <div class="min-w-0">
                    <h1>{{ $bank->displayName() }}</h1>
                    <p class="opacity-80 mt-2">{{ $bank->name }}@if ($bank->name_kz && $bank->name_kz !== $bank->name) · {{ $bank->name_kz }}@endif</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                {{-- A207 · тип организации --}}
                <span class="chip " title="{{ $bank->kindEnum()->hint() }}">{{ $bank->kindEnum()->label() }}@if ($bank->is_state) · государственный@endif</span>
                <span class="chip">@include('partials.icon', ['i' => 'shield', 'c' => 'w-3.5 h-3.5']) {{ $bank->deposit_insured ? 'участник '.($bank->country?->guaranteeName() ?? 'гарантирования вкладов') : 'вклады не застрахованы' }}</span>
                @if ($bank->license)<span class="chip">лицензия {{ $bank->license }}</span>@endif
                @if ($bank->founded_year)<span class="chip">с {{ $bank->founded_year }} года</span>@endif
                <span class="chip mono">{{ $bank->code }}</span>
            </div>
            <div class="act-row flex flex-wrap gap-2">{{-- A396 · на телефоне — иконки --}}
                <a href="#deposits" class="btn btn-primary act-main">Вклады банка @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>
                <a href="#review-form" class="btn btn-ghost" title="Оставить отзыв" aria-label="Оставить отзыв">@include('partials.icon', ['i' => 'star', 'c' => 'w-4 h-4']) <span class="lbl">Оставить отзыв</span></a>
                @include('partials.fav', ['type' => 'bank', 'id' => $bank->id, 'on' => auth()->user()?->hasFavorite($bank), 'wide' => true]){{-- A28 --}}
                @include('partials.compare-toggle', ['type' => 'banks', 'item' => $bank, 'wide' => true]){{-- A53 --}}
                @if ($bank->website)<a href="{{ $bank->website }}" target="_blank" rel="noopener nofollow" class="btn btn-outline" title="Сайт банка" aria-label="Сайт банка"><span class="lbl">Сайт банка</span> @include('partials.icon', ['i' => 'external', 'c' => 'w-4 h-4'])</a>@endif
            </div>
        </div>

        <a href="{{ $bestOffer ? route('deposits.show', $bestOffer->product) : '#deposits' }}" class="card card-ink lift col-span-6 lg:col-span-2 p-6 lg:p-7 flex flex-col justify-between gap-6 min-h-[240px]" data-reveal style="--d:.06s">
            <div class="flex items-start justify-between gap-3">
                <span class="text-sm font-semibold opacity-70">Лучшая ставка</span>
                @if ($bestOffer)<span class="chip !bg-white/10 !text-current">{{ $bestOffer->product->type->label() }}</span>@endif
            </div>
            @if ($bestOffer)
                <p class="num-hero"><span x-data x-count="{{ number_format((float) ($bestOffer->rate->effective_rate ?? $bestOffer->rate->rate), 2, '.', '') }}">{{ number_format((float) ($bestOffer->rate->effective_rate ?? $bestOffer->rate->rate), 2, ',', '') }}</span><sup class="text-[.45em] font-semibold align-[.9em] ml-0.5 opacity-60">%</sup></p>
                <div class="text-sm">
                    <p class="font-semibold truncate">{{ $bestOffer->product->name }}</p>
                    <p class="opacity-60">@if ($bestOffer->rate->effective_rate !== null)По договору {{ rate_format($bestOffer->rate->rate) }}@endif @if ($bestOffer->rate->term_months)на {{ $bestOffer->rate->term_months }} мес., @endif с {{ $bestOffer->rate->valid_from->translatedFormat('j F Y') }}</p>
                </div>
            @else
                <p class="text-lg opacity-70">Ставок по вкладам пока нет в базе.</p>
            @endif
        </a>
    </section>

    @if ($bank->description || $bank->features !== null)
        <section class="card p-6 lg:p-8 space-y-4" data-reveal aria-label="О банке">
            @if ($bank->description)<p class="text-[15px] leading-[1.55] max-w-2xl">{{ $bank->description }}</p>@endif
            {{-- A207 · что можно сделать в банке: есть — ярко, нет — бледно и зачёркнуто --}}
            @if ($bank->features !== null)
                <ul class="flex flex-wrap gap-x-4 gap-y-1.5 text-sm" aria-label="Что можно сделать">
                    @foreach (\App\Enums\BankFeature::cases() as $f)
                        <li class="feat {{ $bank->hasFeature($f) ? 'on' : 'off' }}" title="{{ $bank->hasFeature($f) ? 'есть' : 'нет' }}">@include('partials.icon', ['i' => $bank->hasFeature($f) ? $f->icon() : 'x', 'c' => 'w-3.5 h-3.5']) {{ $f->label() }}</li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    {{-- Три рейтинга рядом --}}
    <section class="card p-2" data-reveal>
        {{-- A606 · авторская оценка — когда автор оценил хотя бы один банк страны --}}
        @php $kinds = collect(RatingKind::cases())->reject(fn ($k) => $k === RatingKind::Author && ! $totalRanked[$k->value])->values(); @endphp
        <div class="grid {{ $kinds->count() > 2 ? 'md:grid-cols-3' : 'md:grid-cols-2' }}">
            @foreach ($kinds as $k => $kind)
                @php
                    $val = $score?->score($kind);
                    if ($kind === RatingKind::Objective && ! ($score?->objective['has_data'] ?? false)) { $val = null; }
                    $rank = $score?->rank($kind);
                @endphp
                <div class="p-5 lg:p-6 flex items-center gap-5 {{ $k ? 'border-t md:border-t-0 md:border-l border-[var(--line)]' : '' }}">
                    @include('partials.gauge', ['score' => $val, 'color' => $kind->color(), 'size' => 112])
                    <div class="min-w-0 space-y-1.5">
                        <p class="font-semibold flex items-center gap-2">@include('partials.icon', ['i' => $kind->icon(), 'c' => 'w-4 h-4', ]) {{ $kind->label() }}</p>
                        <p class="text-[13px] muted">{{ $kind->hint() }}</p>
                        <p class="text-[13px] flex items-center gap-2 flex-wrap">
                            @if ($rank)<span class="kicker"><b>#{{ $rank }}</b> из {{ $totalRanked[$kind->value] }}</span>@endif
                            @include('partials.delta', ['d' => $score?->delta($kind)])
                        </p>
                        <p class="text-[13px]">
                            @switch($kind)
                                @case(RatingKind::Author) @if ($score?->author) <a href="#verdict" class="font-semibold hover:underline">вывод редакции →</a> @else <span class="faint">оценки пока нет</span> @endif @break
                                @case(RatingKind::Objective) <a href="#breakdown" class="font-semibold hover:underline">из чего сложился →</a> @break
                                @case(RatingKind::People) @if ($people) <a href="#reviews" class="font-semibold hover:underline">{{ $people['count'] }} {{ plural($people['count'], 'отзыв', 'отзыва', 'отзывов') }} →</a> @else <a href="#review-form" class="font-semibold hover:underline">станьте первым →</a> @endif @break
                            @endswitch
                        </p>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- A171 · номера секций идут подряд, сколько бы секций ни было (раньше: 01, без номера, без номера, 02, 04) --}}
    @php $sec = 0; @endphp
    {{-- Вклады — на всю ширину: карточке предложения нужна широкая сетка --}}
    <section id="deposits" class="offers space-y-3 scroll-mt-32">{{-- A36: .offers — контейнер для раскладки карточки вклада --}}
        <div class="flex items-end justify-between gap-3 px-1">
            <div>
                <p class="kicker"><b>{{ sprintf('%02d', ++$sec) }}</b> / Вклады</p>
                <h2 class="font-display font-bold text-[22px] sm:text-2xl mt-1">Все вклады {{ $bank->displayName() }}</h2>
            </div>
            @if ($offers->isNotEmpty())<a href="{{ route('deposits.index', ['bank' => [$bank->slug]]) }}" class="text-sm font-semibold muted hover:text-[var(--text)] whitespace-nowrap">в каталоге →</a>@endif
        </div>
        @forelse ($offers as $i => $o)
            @include('deposits._offer', ['o' => $o, 'first' => $i === 0 && $offers->count() > 1, 'i' => $i])
        @empty
            <div class="card p-8 text-center"><p class="font-semibold">Вкладов пока нет</p></div>
        @endforelse
    </section>

    {{-- A33 · Карты и пакеты услуг банка --}}
    @if ($cardOffers->isNotEmpty() || $packages->isNotEmpty())
        <section id="cards" class="space-y-3 scroll-mt-32">
            <div class="flex items-end justify-between gap-3 px-1">
                <div>
                    <p class="kicker"><b>{{ sprintf('%02d', ++$sec) }}</b> / Карты и пакеты</p>
                    <h2 class="font-display font-bold text-[22px] sm:text-2xl mt-1">Карты {{ $bank->displayName() }}</h2>
                </div>
                @if ($cardOffers->isNotEmpty())<a href="{{ route('cards.index', ['bank' => [$bank->slug]]) }}" class="text-sm font-semibold muted hover:text-[var(--text)] whitespace-nowrap">в каталоге →</a>@endif
            </div>
            @include('cards._split', ['offers' => $cardOffers, 'offerFrom' => 'bank', 'limit' => 24]) {{-- A54 · физлицам / бизнесу, по видам --}}
            @if ($packages->isNotEmpty())
                <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4 pt-2">
                    @foreach ($packages as $i => $p)@include('packages._card', ['p' => $p, 'i' => $i])@endforeach
                </div>
            @endif
        </section>
    @endif

    {{-- A85 · Кредиты банка --}}
    @if ($loanOffers->isNotEmpty())
        <section id="loans" class="space-y-3 scroll-mt-32">
            <div class="flex items-end justify-between gap-3 px-1">
                <div>
                    <p class="kicker"><b>{{ sprintf('%02d', ++$sec) }}</b> / Кредиты</p>
                    <h2 class="font-display font-bold text-[22px] sm:text-2xl mt-1">Кредиты {{ $bank->displayName() }}</h2>
                </div>
                <a href="{{ route('loans.index', ['bank' => [$bank->slug], 'audience' => 'all']) }}" class="text-sm font-semibold muted hover:text-[var(--text)] whitespace-nowrap">в каталоге →</a>
            </div>
            <div class="grid gap-3">
                @foreach ($loanOffers->take(12) as $i => $o)@include('loans._offer', ['o' => $o, 'i' => $i, 'offerFrom' => 'bank'])@endforeach
            </div>
        </section>
    @endif

    <div class="grid xl:grid-cols-[minmax(0,1fr)_360px] gap-4 lg:gap-6 items-start">
        <div class="space-y-4 lg:space-y-6 min-w-0">
            {{-- Разбор объективного рейтинга --}}
            <section id="breakdown" class="card p-6 lg:p-7 scroll-mt-32" data-reveal>
                <div class="flex items-start justify-between gap-3 mb-5">
                    <div>
                        <p class="kicker"><b>{{ sprintf('%02d', ++$sec) }}</b> / Объективный рейтинг</p>
                        <h2 class="font-display font-bold text-[22px] mt-1">Из чего сложилась оценка</h2>
                    </div>
                    <a href="{{ route('ratings') }}#method" class="text-sm font-semibold muted hover:text-[var(--text)] whitespace-nowrap">методика →</a>
                </div>
                <div class="grid sm:grid-cols-2 gap-x-8">
                    @foreach ($criteria as $key => [$label, $hint])
                        @php $v = $score?->objective['criteria'][$key] ?? 0; @endphp
                        <div class="list-row !block sm:[&:nth-child(2)]:border-t-0 !py-4">
                            <div class="flex items-baseline justify-between gap-3">
                                <p class="font-semibold">{{ $label }} <span class="text-xs muted font-normal tabular">вес {{ round(($weights[$key] ?? 0) * 100) }}%</span></p>
                                <b class="tabular">{{ round($v * 100) }}<span class="text-xs muted">/100</span></b>
                            </div>
                            <div class="meter mt-2"><i style="width: {{ round($v * 100) }}%; background: var(--s-objective)"></i></div>
                            <p class="text-xs muted mt-1.5">{{ $hint }}</p>
                        </div>
                    @endforeach
                </div>
                @if (! $bank->assets_bn || ! $bank->founded_year)
                    <p class="text-xs faint mt-4 flex gap-2">@include('partials.icon', ['i' => 'info', 'c' => 'w-4 h-4 flex-none']) Нет данных об {{ ! $bank->assets_bn ? 'активах' : '' }}{{ ! $bank->assets_bn && ! $bank->founded_year ? ' и ' : '' }}{{ ! $bank->founded_year ? 'годе основания' : '' }} — эти части надёжности не учтены и не штрафуют банк.</p>
                @endif
            </section>

            {{-- Авторский вывод --}}
            @if ($score?->author && ($score->author->verdict || $score->author->pros || $score->author->cons))
                @php $a = $score->author; @endphp
                <section id="verdict" class="card p-6 lg:p-7 scroll-mt-32" data-reveal>
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div>
                            <p class="kicker"><b>{{ sprintf('%02d', ++$sec) }}</b> / Мнение редакции</p>
                            <h2 class="font-display font-bold text-[22px] mt-1">Авторская оценка <span class="muted tabular">{{ score_format($a->score) }} / 5</span></h2>
                        </div>
                        <span class="text-xs muted whitespace-nowrap">{{ $a->period->translatedFormat('j F Y') }}</span>
                    </div>
                    @if ($a->verdict)<p class="text-[15px] leading-[1.6] whitespace-pre-line">{{ $a->verdict }}</p>@endif
                    @if ($a->pros || $a->cons)
                        <div class="grid sm:grid-cols-2 gap-4 mt-5">
                            @foreach ([['Плюсы', $a->pros ?? [], 'plus', 'var(--ok)'], ['Минусы', $a->cons ?? [], 'minus', 'var(--bad)']] as [$title, $items, $icon, $c])
                                @if ($items)
                                    <div class="plate p-4">
                                        <p class="label mb-2">{{ $title }}</p>
                                        <ul class="space-y-1.5 text-sm">@foreach ($items as $it)<li class="flex gap-2">@include('partials.icon', ['i' => $icon, 'c' => 'w-4 h-4 mt-0.5 flex-none']) <span>{{ $it }}</span></li>@endforeach</ul>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif

            {{-- Отзывы (A90 · общая лента: о банке и его продуктах) --}}
            @include('reviews._section', ['kicker' => '<b>'.sprintf('%02d', ++$sec).'</b> / Народный рейтинг'])
        </div>

        {{-- Правая колонка --}}
        <aside class="space-y-4 lg:space-y-6 xl:sticky xl:top-[88px]">
            <section class="card p-6" data-reveal>
                <h2 class="font-display font-bold text-xl mb-2">О банке</h2>
                <dl>
                    @foreach (array_filter([
                        ['Код', $bank->code],
                        $bank->bin ? ['БИН', $bank->bin] : null,
                        $bank->swift ? ['SWIFT', $bank->swift] : null,
                        $bank->license ? ['Лицензия', $bank->license] : null,
                        $bank->founded_year ? ['Основан', $bank->founded_year.' г.'] : null,
                        $bank->assets_bn ? ['Активы', number_format((float) $bank->assets_bn, 0, ',', ' ').' млрд '.currency_symbol()] : null,
                        $bank->capital_bn ? ['Капитал', number_format((float) $bank->capital_bn, 0, ',', ' ').' млрд '.currency_symbol()] : null,
                        [$bank->country?->guaranteeName() ?? 'Гарантия вкладов', $bank->deposit_insured ? 'участник' : 'нет'],
                        $bank->phone ? ['Телефон', $bank->phone] : null,
                        $bank->website ? ['Сайт', preg_replace('#^https?://(www\.)?#', '', rtrim($bank->website, '/'))] : null,
                    ]) as [$k, $v])
                        <div class="list-row !py-2.5 justify-between"><dt class="muted text-sm">{{ $k }}</dt><dd class="font-semibold text-right tabular text-sm">{{ $v }}</dd></div>
                    @endforeach
                </dl>
                @if ($bank->financials_at)<p class="text-xs faint mt-3">Финансы — на {{ $bank->financials_at->translatedFormat('j F Y') }}, источник {{ $bank->country?->regulatorName() ?? 'регулятор' }}.</p>@endif
            </section>

            @include('reviews._form', ['target' => $bank, 'type' => 'bank', 'mine' => $mine, 'options' => $reviewOptions])
            @include('ratings._author_places', ['about' => $bank]) {{-- A302 --}}
            @include('perks._block', ['about' => $bank]) {{-- A306 --}}
            @include('blog._about', ['about' => $bank, 'title' => 'О банке в журнале']) {{-- A37 --}}
            @include('news._about', ['about' => $bank, 'title' => 'Новости банка']) {{-- A102 --}}
        </aside>
    </div>
</div>
@endsection
