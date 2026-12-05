{{-- A294 · Ставка и инфляция: ключевая (базовая) ставка центробанка, годовая инфляция и цель — строками, как «Курсы валют».
     $d['macro'] — App\Services\Macro\MacroIndicators::board(). Нет данных — блока нет. --}}
@php
    $mc = $d['macro'] ?? ['items' => []];
    $rows = array_values(array_intersect_key($mc['items'], array_flip(['key_rate', 'inflation'])));
    $target = $mc['items']['inflation_target'] ?? null;
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
    $spark = function (array $t) {
        if (count($t) < 2) return null;
        $min = min($t); $max = max($t); $span = max($max - $min, 0.25);
        $n = count($t) - 1;
        return collect($t)->map(fn ($v, $i) => round($i / $n * 64, 1).','.round(22 - ($v - $min) / $span * 20, 1))->implode(' ');
    };
    $next = $mc['items']['key_rate']['next'] ?? null;
    $url = $mc['items']['key_rate']['url'] ?? null;
@endphp
@if ($rows)
<section class="card p-6 space-y-5 macro-card" data-reveal>
    <div class="flex items-start justify-between gap-3">
        <h2 class="font-display font-bold text-xl">{{ $w['title'] ?: 'Ставка и инфляция' }}</h2>
        @if ($mc['source'])
            <a @if ($url) href="{{ $url }}" target="_blank" rel="noopener" @endif class="chip shrink-0 hover:!bg-[var(--ink)] hover:!text-[var(--ink-text)] transition">
                @if ($mc['country'] ?? null)@include('partials.flag', ['code' => $mc['country']->flagCode(), 'round' => true, 'c' => 'w-3.5 h-3.5'])@endif{{ $mc['source'] }}@if ($url) @include('partials.icon', ['i' => 'external', 'c' => 'w-3 h-3'])@endif
            </a>
        @endif
    </div>
    <ul class="fx-list">
        @foreach ($rows as $n => $i)
            @php
                $dl = $i['delta'];
                $tone = $dl && $i['key'] === 'inflation' ? ($dl > 0 ? 'is-down' : 'is-up') : '';
            @endphp
            <li class="fx-row" style="--d: {{ 0.04 * $n }}s">
                <span class="icon-tile !w-9 !h-9 !rounded-full">@include('partials.icon', ['i' => $i['key'] === 'inflation' ? 'trend' : 'percent', 'c' => 'w-4 h-4'])</span>
                <span class="min-w-0">
                    <b class="block leading-tight">{{ $i['label'] }}</b>
                    <span class="block text-xs muted truncate">@if ($i['monthly']){{ \Illuminate\Support\Str::ucfirst($i['date']->translatedFormat('F Y')) }}, г/г@else{{ $i['key'] === 'key_rate' ? 'с' : 'на' }} {{ $i['date']->translatedFormat('j F Y') }}@endif</span>
                </span>
                @if ($pts = $spark($i['trend']))
                    <svg class="fx-spark {{ $tone }}" viewBox="0 0 64 24" preserveAspectRatio="none" aria-hidden="true"><polyline points="{{ $pts }}" pathLength="1"/></svg>
                @else
                    <span></span>
                @endif
                <span class="text-right">
                    <b class="block font-display font-semibold text-lg tabular leading-tight whitespace-nowrap">{{ $pct($i['value']) }}<span class="text-xs muted font-sans font-medium">&nbsp;%</span></b>
                    @if ($dl !== null)
                        <span class="fx-delta {{ $tone }}" @if ($i['since']) title="к {{ $i['since']->translatedFormat('j F Y') }}" @endif>{{ $dl > 0 ? '▲' : '▼' }}&nbsp;{{ $pct(abs($dl)) }}</span>
                    @endif
                </span>
            </li>
        @endforeach
    </ul>
    @if ($target || ($next && abs($next['value'] - ($mc['items']['key_rate']['value'] ?? 0)) >= 0.001))
        <p class="plate px-4 py-3 text-sm flex flex-wrap gap-x-4 gap-y-1">
            @if ($target)<span><span class="muted">Цель по инфляции</span> <b class="tabular">{{ $pct($target['value']) }}%</b></span>@endif
            @if ($next && abs($next['value'] - ($mc['items']['key_rate']['value'] ?? 0)) >= 0.001)<span><span class="muted">С {{ $next['date']->translatedFormat('j F') }}</span> <b class="tabular">{{ $pct($next['value']) }}%</b></span>@endif
        </p>
    @endif
</section>
@endif
