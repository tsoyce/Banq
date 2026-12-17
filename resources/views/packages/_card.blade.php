{{-- A33 · Карточка пакета услуг в списке. $p — ServicePackage (bank, cards). --}}
@php $sign = currency_symbol($p->bank->country?->currency); @endphp
{{-- A53 · обёртка: кнопка сравнения не может лежать внутри ссылки --}}
<div class="relative">
<a href="{{ route('packages.show', $p) }}" class="card lift p-6 flex flex-col gap-5 h-full pkg-card" data-reveal style="--d: {{ 0.03 * ($i ?? 0) }}s">
    {{-- A544 · предмет сверху: карты пакета стоят на светлой сцене, при наведении расходятся --}}
    @php $show = $p->loadMissing(['cards.bank', 'cards.paymentSystems', 'cards.tiers'])->cards->take(3)->values(); @endphp
    @if ($show->isNotEmpty())
        <span class="pkg-stage" aria-hidden="true" style="--n: {{ $show->count() }}">
            @foreach ($show as $k => $c)
                <span class="pkg-stage-card" style="--k: {{ $k - ($show->count() - 1) / 2 }}; --z: {{ 10 - abs($k - intdiv($show->count(), 2)) }}">@include('partials.plastic', ['card' => $c, 'tilt' => false, 'c' => null])</span>
            @endforeach
        </span>
    @endif
    <div class="flex items-center gap-3 pr-12">
        {{ $p->bank->markHtml('!w-10 !h-10 !text-[0.6rem]') }}
        {{-- A525: сегмент — в строке банка; чип справа сжимал название в две строки --}}
        <div class="min-w-0 flex-1"><p class="text-sm muted truncate">{{ $p->bank->displayName() }} · {{ $p->segmentLabel() }}</p><p class="font-display font-bold text-xl leading-tight">{{ $p->name }}</p></div>
    </div>
    <div>
        <p class="font-display font-bold text-4xl tabular leading-none">
            @if ($p->monthly_fee !== null){{ (float) $p->monthly_fee ? number_format((float) $p->monthly_fee, 0, ',', "\u{202F}") : '0' }}<span class="text-base muted font-semibold"> {{ $sign }}/мес</span>
            @elseif ($p->annual_fee !== null){{ number_format((float) $p->annual_fee, 0, ',', "\u{202F}") }}<span class="text-base muted font-semibold"> {{ $sign }}/год</span>
            @else<span class="muted text-2xl">цена не указана</span>@endif
        </p>
        @if ($p->fee_note)<p class="text-sm text-[var(--ok)] font-semibold mt-2">{{ $p->fee_note }}</p>@endif
    </div>
    @if ($p->perks)
        <ul class="grid gap-1.5">@foreach (array_slice($p->perks, 0, 4) as $perk)<li class="perk !text-sm">@include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4']) {{ $perk }}</li>@endforeach</ul>
    @endif
    @if ($p->cards->isNotEmpty())
        <p class="text-xs muted mt-auto pt-3 border-t border-[var(--line)] truncate">{{ $p->cards->count() }} {{ plural($p->cards->count(), 'карта', 'карты', 'карт') }} в пакете: {{ $p->cards->pluck('name')->implode(', ') }}</p>
    @endif
</a>
@include('partials.compare-toggle', ['type' => 'packages', 'item' => $p, 'class' => 'absolute top-4 right-4 z-10'])
</div>
