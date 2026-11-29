{{-- A90 · Народная оценка предмета: средняя, звёзды, распределение 5→1, критерии, «рекомендуют». $s — ReviewStats::for(), $type. --}}
<div class="rv-summary plate p-5">
    <div class="rv-summary-main">
        <p class="num-card">{{ score_format($s['avg']) }}</p>
        <div class="mt-2">@include('partials.stars', ['score' => $s['avg']])</div>
        <p class="text-xs muted mt-1">{{ $s['count'] }} {{ plural($s['count'], 'оценка', 'оценки', 'оценок') }}</p>
        @if ($s['recommend'] !== null)
            <p class="rv-rec mt-3"><b class="tabular">{{ $s['recommend'] }}%</b> рекомендуют</p>
        @endif
    </div>
    <div class="space-y-1.5 min-w-0">
        @foreach ($s['dist'] as $n => $c)
            <div class="dist-row"><span class="muted">{{ $n }}★</span><div class="meter"><i style="width: {{ $s['count'] ? round($c / $s['count'] * 100) : 0 }}%"></i></div><span class="text-right muted">{{ $c }}</span></div>
        @endforeach
    </div>
    @if (! empty($s['criteria']))
        <div class="rv-criteria">
            @foreach ($s['criteria'] as $label => $v)
                <div>
                    <div class="flex justify-between text-[13px]"><span class="muted truncate">{{ $label }}</span><b class="tabular">{{ score_format($v) }}</b></div>
                    <div class="meter mt-1"><i style="width: {{ $v / 5 * 100 }}%"></i></div>
                </div>
            @endforeach
        </div>
    @endif
</div>
<p class="text-xs faint mt-2">В рейтинг идёт взвешенная оценка {{ score_format($s['score'], 2) }}: пока отзывов мало, она тянется к средней по рынку.@if (($type ?? null) === 'bank') Учтены отзывы о банке и его продуктах.@endif</p>
