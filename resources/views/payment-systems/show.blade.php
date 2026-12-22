{{-- A33 · Платёжная система: шапка в фирменном градиенте, лестница уровней с привилегиями, банки и карты страны в этой системе. A220 — лестница + матрица. --}}
@extends('layouts.app', ['canonical' => route('payment-systems.show', $system), 'title' => $system->name.' — уровни карт и банки', 'description' => $system->name.': '.($system->description ?? '').' Уровни карт и привилегии, карты банков '.(country()?->genitive() ?? '').'.'])

@section('content')
<div class="space-y-5">
    <nav class="text-sm muted flex items-center gap-2 px-1 flex-wrap">
        <a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span>
        <a href="{{ route('payment-systems.index') }}" class="hover:text-[var(--text)]">Платёжные системы</a><span class="faint">/</span><span>{{ $system->name }}</span>
    </nav>

    <section class="grid lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] gap-5">
        <div class="card ps-card p-7 md:p-9 flex flex-col justify-between gap-10 min-h-[320px]" style="--ps-grad: {{ $system->gradient() }}" data-reveal>
            <span class="text-[52px] leading-none relative z-10">@include('partials.ps-mark', ['ps' => $system])</span>
            <div class="relative z-10">
                <div class="flex flex-wrap gap-2 mb-4"><span class="chip !bg-white/15 !text-white">{{ $system->scopeLabel() }} система</span>@include('reviews._badge', ['target' => $system, 'light' => true]){{-- A90 --}}</div>
                <h1 class="font-display font-bold text-5xl sm:text-6xl leading-[1.02]">{{ $system->name }}</h1>
                @if ($system->description)<p class="mt-4 max-w-2xl opacity-85">{{ $system->description }}</p>@endif
                <div class="mt-6">@include('partials.compare-toggle', ['type' => 'payment-systems', 'item' => $system, 'wide' => true])</div>{{-- A53 --}}
            </div>
        </div>
        {{-- A220 · только непустые цифры: нули («0 карт», «0 банков») не показываем --}}
        @php($stats = array_filter([
            'Уровней' => $system->tiers->where('is_active', true)->count(),
            'Карт в каталоге' => $offers->count(),
            'Банков' => $banks->count(),
            'Основана' => $system->founded_year,
        ]))
        <div class="card p-0 overflow-hidden" data-reveal style="--d:.06s">
            <div class="cells cols-2 h-full">
                @foreach ($stats as $label => $v)
                    <div class="!p-6 {{ $loop->last && $loop->count % 2 ? 'col-span-2' : '' }}"><p class="cell-label">{{ $label }}</p><p class="font-display font-bold text-4xl tabular mt-2">{{ $v }}</p></div>
                @endforeach
                @if ($system->headquarters || $system->wallets || $system->website)
                <div class="!p-6 col-span-2">
                    @if ($system->headquarters)<p class="cell-label">Штаб-квартира</p><p class="font-semibold mt-2">{{ $system->headquarters }}</p>@endif
                    @if ($system->wallets)<div class="flex flex-wrap gap-1.5 mt-3">@foreach ($system->wallets as $w)<span class="chip">{{ config('banq.cards.wallets.'.$w, $w) }}</span>@endforeach</div>@endif
                    @if ($system->website)<a href="{{ $system->website }}" target="_blank" rel="noopener nofollow" class="text-sm font-semibold mt-3 inline-flex items-center gap-1 muted hover:text-[var(--text)]">{{ parse_url($system->website, PHP_URL_HOST) }} @include('partials.icon', ['i' => 'external', 'c' => 'w-3.5 h-3.5'])</a>@endif
                </div>
                @endif
            </div>
        </div>
    </section>

    @if ($ladders->isNotEmpty())
        {{-- A220 · лестница уровней: однородные плитки «что добавилось на ступени» + матрица привилегий по всем уровням --}}
        <section class="card p-6 md:p-8" data-reveal x-data="{ aud: '{{ $ladders->keys()->first() }}', hl: null }">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="kicker mb-1"><b>01</b> / линейка</p>
                    <h2 class="font-display font-bold text-2xl">Уровни карт</h2>
                </div>
                @if ($ladders->count() > 1)
                    <div class="aud-tabs" role="tablist" aria-label="Для кого">
                        @foreach ($ladders as $group => $l)
                            <button type="button" role="tab" :class="aud === '{{ $group }}' && 'is-active'" @click="aud = '{{ $group }}'">@include('partials.icon', ['i' => $group === 'business' ? 'layers' : 'user', 'c' => 'w-4 h-4']) {{ $group === 'business' ? 'Бизнесу' : 'Физлицам' }} <span class="count">{{ $l['tiers']->count() }}</span></button>
                        @endforeach
                    </div>
                @endif
            </div>

            @foreach ($ladders as $group => $l)
                @php($n = $l['tiers']->count())
                <div @if (! $loop->first) x-cloak @endif x-show="aud === '{{ $group }}'">
                    <ol class="tier-ladder mt-6">
                        @foreach ($l['tiers'] as $i => $t)
                            @php($stat = $byTier[$t->id] ?? null)
                            @php($fresh = $l['fresh'][$t->id] ?? [])
                            <li id="tier-{{ $t->code }}" class="tier-tile scroll-mt-24" @mouseenter="hl = {{ $t->id }}" @mouseleave="hl = null" :class="hl === {{ $t->id }} && 'is-hl'">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="kicker"><b>{{ str_pad($t->level, 2, '0', STR_PAD_LEFT) }}</b> / {{ $n }}</span>
                                    <span class="chip !text-[0.7rem] !py-0.5">{{ $t->segmentLabel() }}</span>
                                </div>
                                @include('partials.tier-badge', ['tier' => $t, 'c' => 'w-full mt-3'])
                                <p class="font-display font-bold text-lg leading-tight mt-3">{{ $t->shortName() }}</p>
                                @if ($fresh)
                                    <ul class="grid gap-1.5 mt-3">
                                        @foreach (array_slice($fresh, 0, 4) as $p)<li class="perk !text-[0.83rem]">@include('partials.icon', ['i' => $i ? 'plus' : 'check', 'c' => 'w-3.5 h-3.5']) {{ $p }}</li>@endforeach
                                        @if (count($fresh) > 4)<li class="text-xs faint pl-6">ещё {{ count($fresh) - 4 }}</li>@endif
                                    </ul>
                                @elseif ($t->description)
                                    <p class="text-[0.83rem] muted mt-3 line-clamp-4">{{ $t->description }}</p>
                                @elseif ($i)
                                    <p class="text-[0.83rem] faint mt-3">Как {{ $l['tiers'][$i - 1]->shortName() }}</p>
                                @endif
                                @if ($stat)
                                    <a href="#ps-cards" class="tier-tile-foot">
                                        <span class="flex -space-x-1.5">@foreach (array_slice($stat['banks'], 0, 4) as $b){{ $b->markHtml('!w-6 !h-6 !text-[0.42rem] ring-2 ring-[var(--card-2)]') }}@endforeach</span>
                                        <span>{{ $stat['cards'] }} {{ plural($stat['cards'], 'карта', 'карты', 'карт') }}</span>
                                    </a>
                                @endif
                            </li>
                        @endforeach
                    </ol>

                    @if ($l['rows'] && $n > 1)
                        <div class="tier-matrix-wrap mt-6">
                            <table class="tier-matrix">
                                <thead>
                                    <tr>
                                        <th scope="col"><span class="sr-only">Привилегия</span></th>
                                        @foreach ($l['tiers'] as $t)
                                            <th scope="col" :class="hl === {{ $t->id }} && 'is-hl'" @mouseenter="hl = {{ $t->id }}" @mouseleave="hl = null"><a href="#tier-{{ $t->code }}">{{ $t->shortName() }}</a></th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($l['rows'] as $title => $cells)
                                        <tr>
                                            <th scope="row">{{ $title }}</th>
                                            @foreach ($l['tiers'] as $t)
                                                @php($v = $cells[$t->id] ?? null)
                                                <td :class="hl === {{ $t->id }} && 'is-hl'">
                                                    @if ($v === true)<span class="tm-yes" aria-label="есть">@include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4'])</span>
                                                    @elseif ($v)<span class="tm-val">{{ $v }}</span>
                                                    @else<span class="tm-no" aria-label="нет">—</span>@endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endforeach

            @php($sources = $system->tiers->map->sourceUrl()->filter()->map(fn ($u) => parse_url($u, PHP_URL_HOST))->unique()->values())
            <p class="text-xs faint mt-5">Типичный набор уровня у платёжной системы; условия конкретной карты задаёт банк.@if ($sources->isNotEmpty()) Источник: @foreach ($sources as $h)<a href="{{ $system->tiers->first(fn ($t) => parse_url((string) $t->sourceUrl(), PHP_URL_HOST) === $h)->sourceUrl() }}" target="_blank" rel="noopener nofollow" class="underline underline-offset-2 hover:text-[var(--text)]">{{ $h }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach @endif</p>
        </section>
    @endif

    <section id="ps-cards" class="space-y-3 scroll-mt-24" data-reveal>
        <div class="flex items-end justify-between gap-3 px-1">
            <h2 class="font-display font-bold text-2xl">Карты {{ $system->displayName() }} в банках {{ country()?->genitive() }}</h2>
            @if ($offers->isNotEmpty())<a href="{{ route('cards.index', ['system' => [$system->slug]]) }}" class="text-sm font-semibold muted hover:text-[var(--text)] whitespace-nowrap">В каталоге →</a>@endif
        </div>
        @if ($offers->isNotEmpty())
            @include('cards._split', ['offers' => $offers, 'offerFrom' => 'ps:'.$system->slug, 'limit' => 40]) {{-- A54 · физлицам / бизнесу, по видам --}}
        @else
            <div class="card p-10 text-center muted">Карт {{ $system->displayName() }} в каталоге пока нет.</div>
        @endif
    </section>

    @include('perks._block', ['about' => $system, 'title' => 'Плюшки '.$system->displayName()]) {{-- A306 --}}
    @include('ratings._author_places', ['about' => $system]) {{-- A302 --}}

    @include('reviews._block', ['target' => $system]){{-- A90 · оценки в стране витрины --}}

    @include('blog._about', ['about' => $system, 'title' => $system->displayName().' в журнале', 'limit' => 3]) {{-- A37 --}}
    @include('news._about', ['about' => $system, 'title' => 'Новости '.$system->displayName(), 'limit' => 4]) {{-- A102 --}}

    @if ($others->isNotEmpty())
        <section class="flex flex-wrap gap-2 px-1" data-reveal>
            <span class="label w-full mb-1">Другие системы</span>
            @foreach ($others as $o)
                <a href="{{ route('payment-systems.show', $o) }}" class="pill"><span class="ps-tile !w-8 !h-6 !text-[11px]" style="--ps: {{ $o->gradient() }}">@include('partials.ps-mark', ['ps' => $o])</span> {{ $o->name }}</a>
            @endforeach
        </section>
    @endif
</div>
@endsection
