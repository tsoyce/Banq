{{-- A62 · Вклады: лидеры по типам крупными цифрами + топ ставок (по одной на пару «банк + тип»). --}}
@php
    $top = $d['top'] ?? collect(); $leaders = $d['leaders'] ?? collect();
    $mark = fn ($bank) => \Illuminate\Support\Str::limit($bank->code, 4, '');
    $maxRate = (float) ($d['best']?->rate ?? 20); $minRate = (float) ($top->min('rate') ?? 0) * 0.92;
@endphp
<section id="deposits" class="card w-card scroll-mt-32" data-reveal>
    @include('widgets._head', ['title' => $w['title'] ?: 'Вклады', 'icon' => 'piggy', 'href' => route('deposits.index'), 'more' => $narrow ? null : 'Все вклады'])
    @if ($top->isEmpty())
        <p class="empty">Ставки по вкладам {{ country()?->genitive() }} появятся, как только будут загружены данные банков.</p>
    @else
        @unless ($narrow)
            <div class="dep-leaders">
                @foreach ($leaders as $i => $l)
                    <a @if ($l['rate']) href="{{ route('deposits.show', $l['rate']->product) }}" @endif class="dep-leader {{ $i === 0 ? 'is-first' : '' }}">
                        <span class="text-xs sm:text-sm font-semibold truncate">{{ $l['type']->label() }}</span>
                        <span class="dep-leader-num">@if ($l['rate'])<span x-data x-count="{{ number_format((float) $l['rate']->rate, 2, '.', '') }}">{{ number_format((float) $l['rate']->rate, 2, ',', '') }}</span><small>%</small>@else<span class="faint">—</span>@endif</span>
                        <span class="text-xs muted">@if ($l['rate']){{ $l['rate']->product->bank->displayName() }} · из {{ $l['count'] }}@else{{ $l['type']->hint() }}@endif</span>
                    </a>
                @endforeach
            </div>
        @endunless
        <div class="overflow-x-auto -mx-2">
            <table class="table">
                <tbody>
                @foreach ($top as $i => $r)
                    <tr class="cursor-pointer" onclick="location.href='{{ route('deposits.show', $r->product) }}'">
                        <td class="muted tabular w-8 !pl-2">{{ $i + 1 }}</td>
                        <td><div class="flex items-center gap-3">
                            <span class="bank-mark !w-8 !h-8 !text-[0.55rem]" style="--c: {{ $r->product->bank->brand_color ?? 'var(--brand-1)' }}">{{ $mark($r->product->bank) }}</span>
                            <div class="min-w-0"><a href="{{ route('deposits.show', $r->product) }}" class="font-semibold leading-tight block">{{ $r->product->bank->displayName() }}</a><p class="text-xs muted">{{ $r->product->type->label() }}</p></div>
                        </div></td>
                        @unless ($narrow)<td class="hidden sm:table-cell w-[30%]"><div class="meter"><i style="width: {{ max(4, round(((float) $r->rate - $minRate) / max(0.01, $maxRate - $minRate) * 100)) }}%"></i></div></td>@endunless
                        <td class="text-right tabular font-bold text-lg !pr-2">{{ rate_format($r->rate) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
