{{-- A616 · «Лучшая ставка» рядом со слайдером: одна крупная цифра и выбор срока. Срок общий с блоком «Топ ставок» ниже
     ($store.term, resources/js/app.js). $byTerm — App\Support\Market::byTerm(). Без JS — лучшая из всех сроков. --}}
@php
    $first = collect($byTerm)->sortByDesc(fn ($l) => (float) ($l->first()->effective_rate ?? $l->first()->rate))->keys()->first();
    $words = [0 => 'любой срок', 3 => '3 месяца', 6 => 'полгода', 12 => 'год', 24 => '2 года'];
    $nums = collect($byTerm)->map(fn ($l) => (float) ($l->first()->effective_rate ?? $l->first()->rate));
@endphp
<section class="card card-ink best-rate" aria-label="Лучшая ставка по вкладам" data-reveal style="--d:.06s" x-data="bestRate(@js($nums), {{ $first }})">
    <p class="pulse-label">Лучшая ставка</p>
    @foreach ($byTerm as $m => $list)
        @php $r = $list->first(); @endphp
        <a href="{{ route('deposits.show', $r->product) }}" class="best-rate-item group" x-show="$store.term.m === {{ $m }}" @if ($m !== $first) style="display: none" @endif>
            <span class="num-hero best-rate-num"><span x-text="text">{{ number_format((float) ($r->effective_rate ?? $r->rate), 2, ',', '') }}</span><sup>%</sup></span>
            <span class="best-rate-who">{{ $r->product->bank->markHtml('!w-10 !h-10 !text-[0.6rem]') }}
                <span class="min-w-0"><b class="block group-hover:underline underline-offset-4">{{ $r->product->name }}</b>
                <span class="block text-sm opacity-70">{{ $r->product->bank->displayName() }}@if ($r->effective_rate !== null), по договору {{ rate_format($r->rate) }}@endif</span></span></span>
        </a>
    @endforeach
    @if (count($byTerm) > 1)
        <div class="best-rate-terms" role="group" aria-label="Срок вклада">
            @foreach ($byTerm as $m => $list)
                <button type="button" @click="$store.term.set({{ $m }})" :aria-pressed="$store.term.m === {{ $m }}" aria-pressed="{{ $m === $first ? 'true' : 'false' }}">{{ $words[$m] ?? $m.' мес.' }}</button>
            @endforeach
        </div>
    @endif
</section>
