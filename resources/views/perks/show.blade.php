{{-- A297 · Плюшка: что это, у каких карт, пакетов, уровней и банков есть (в стране витрины) и на каких условиях; материалы и места в авторских рейтингах. --}}
@php
    $labels = ['card' => 'Карты', 'package' => 'Пакеты услуг', 'card_tier' => 'Уровни карт', 'payment_system' => 'Платёжные системы', 'bank' => 'Банки'];
    $cardsTotal = ($holders['card'] ?? collect())->count() + ($holders['card_tier'] ?? collect())->sum(fn ($r) => $r['model']->cards_count);
    $n = 0;
@endphp
@extends('layouts.app', [
    'title' => $perk->name.' — у каких карт есть и на каких условиях',
    'description' => $perk->summary ?: $perk->name.': у каких карт и пакетов услуг есть, сколько проходов и на каких условиях.',
])

@section('content')
<div class="space-y-5">
    <nav class="text-sm muted flex items-center gap-2 px-1 flex-wrap">
        <a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span>
        <a href="{{ route('perks.index') }}" class="hover:text-[var(--text)]">Плюшки</a><span class="faint">/</span>
        <a href="{{ route('perks.index', ['kind' => $perk->kind]) }}" class="hover:text-[var(--text)]">{{ \App\Models\Perk::KINDS[$perk->kind][0] ?? '' }}</a>
    </nav>

    <section class="grid lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] gap-5">
        <div class="card p-7 md:p-9 flex flex-col justify-between gap-8" data-reveal>
            <div class="flex items-center gap-4">
                @include('perks._mark', ['perk' => $perk, 'c' => 'is-xl'])
                @if ($perk->provider)<span class="text-sm muted">Оператор<b class="block text-[var(--text)] text-base">{{ $perk->provider }}</b></span>@endif
            </div>
            <div>
                <span class="chip mb-4">@include('partials.icon', ['i' => $perk->kindIcon(), 'c' => 'w-3.5 h-3.5']) {{ $perk->kindLabel() }}</span>
                <h1 class="font-display font-bold text-4xl sm:text-5xl leading-[1.04]">{{ $perk->name }}</h1>
                @if ($perk->summary)<p class="muted mt-4 max-w-2xl text-lg">{{ $perk->summary }}</p>@endif
            </div>
            @if ($perk->website)
                <a href="{{ $perk->website }}" target="_blank" rel="noopener nofollow" class="btn btn-outline w-fit">Сайт программы @include('partials.icon', ['i' => 'external', 'c' => 'w-4 h-4'])</a>
            @endif
        </div>
        <div class="card card-ink p-7 md:p-9 flex flex-col justify-between gap-6" data-reveal style="--d:.06s">
            <span class="text-sm font-semibold opacity-70">Есть у карт {{ country()?->genitive() ? 'банков '.country()->genitive() : '' }}</span>
            <p class="num-hero">{{ $cardsTotal ?: '—' }}</p>
            @if ($perk->highlights)
                <ul class="text-sm space-y-1.5">@foreach ($perk->highlights as $h)<li class="flex gap-2"><span class="opacity-50">—</span>{{ $h }}</li>@endforeach</ul>
            @else
                <p class="text-sm opacity-70">{{ $holders ? 'Список — ниже.' : 'Пока не нашли карт с этой плюшкой.' }}</p>
            @endif
        </div>
    </section>

    <div class="grid lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] gap-5 items-start">
        <div class="space-y-5 min-w-0">
            @foreach ($labels as $type => $label)
                @continue(empty($holders[$type]))
                <section class="card p-5 sm:p-6" data-reveal>
                    <p class="kicker"><b>{{ sprintf('%02d', ++$n) }}</b> / где есть</p>
                    <h2 class="font-display font-bold text-2xl mt-1 mb-3">{{ $label }} <span class="faint tabular text-lg">{{ $holders[$type]->count() }}</span></h2>
                    @foreach ($holders[$type] as $row)
                        @php($m = $row['model'])
                        <a href="{{ match ($type) { 'card' => route('cards.show', $m), 'package' => route('packages.show', $m), 'bank' => route('banks.show', $m), 'payment_system' => route('payment-systems.show', $m), 'card_tier' => route('payment-systems.show', $m->paymentSystem).'#tier-'.$m->code } }}" class="list-row group">
                            @switch($type)
                                @case('card')<span class="perk-plastic" style="background: {{ $m->swatch() }}"></span>@break
                                @case('bank'){{ $m->markHtml() }}@break
                                @case('card_tier')@include('partials.tier-badge', ['tier' => $m, 'c' => 'w-12'])@break
                                @case('payment_system')<span class="perk-mark" style="background: {{ $m->gradient() }}">{{ $m->mark() }}</span>@break
                                @default {{ $m->bank->markHtml() }}
                            @endswitch
                            <span class="flex-1 min-w-0">
                                <span class="block font-semibold truncate group-hover:underline underline-offset-4">{{ in_array($type, ['bank', 'payment_system'], true) ? $m->displayName() : $m->name }}</span>
                                <span class="block text-xs muted truncate">
                                    @if (in_array($type, ['card', 'package'], true)){{ $m->bank->displayName() }}@endif
                                    @if ($type === 'card_tier'){{ $m->paymentSystem->displayName() }} · {{ $m->cards_count }} {{ plural($m->cards_count, 'карта', 'карты', 'карт') }}@endif
                                </span>
                            </span>
                            @if ($row['terms'])<span class="text-sm text-right max-w-[45%] {{ $row['link']->is_unlimited ? 'font-semibold' : 'muted' }}">{{ $row['terms'] }}</span>@endif
                        </a>
                    @endforeach
                </section>
            @endforeach
            @if (! $holders)
                <div class="card p-10 text-center muted" data-reveal>Пока не нашли карт с этой плюшкой {{ country()?->locative() ?? 'в стране' }}.</div>
            @endif
        </div>

        <aside class="space-y-5 min-w-0">
            @if ($perk->description)
                <section class="card p-6 text-[15px] leading-relaxed" data-reveal>
                    <h2 class="font-display font-bold text-xl mb-2">Что это</h2>
                    {!! nl2br(e($perk->description)) !!}
                </section>
            @endif
            @include('ratings._author_places', ['places' => $places])
            @include('blog._about', ['about' => $perk, 'title' => 'В журнале', 'limit' => 4])
            @if ($same->isNotEmpty())
                <section class="card p-5 sm:p-6" data-reveal>
                    <h2 class="font-display font-bold text-xl mb-2">Ещё {{ mb_strtolower(\App\Models\Perk::KINDS[$perk->kind][0] ?? '') }}</h2>
                    @foreach ($same as $p)
                        <a href="{{ $p->url() }}" class="list-row group">@include('perks._mark', ['perk' => $p])<span class="flex-1 min-w-0 font-semibold truncate group-hover:underline">{{ $p->name }}</span>@include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4 muted'])</a>
                    @endforeach
                </section>
            @endif
        </aside>
    </div>
</div>
@endsection
