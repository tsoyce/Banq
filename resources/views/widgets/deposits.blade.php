{{-- A62 · Вклады на главной. A616 · топ ставок на выбранный срок (по одной на банк, по ГЭСВ) и рядом — сколько принесёт выбранная строка.
     Срок общий с «Лучшей ставкой» ($store.term). Ставки на разные сроки в одном списке не смешиваются. Данные — Market::byTerm(). --}}
@php
    $byTerm = $d['byTerm'] ?? []; $limit = $d['count'] ?? 6;
    $first = collect($byTerm)->sortByDesc(fn ($l) => (float) ($l->first()->effective_rate ?? $l->first()->rate))->keys()->first();
    $words = [0 => 'любой срок', 3 => '3 месяца', 6 => 'полгода', 12 => 'год', 24 => '2 года'];
    $calc = ($s['calc'] ?? true) && ! $narrow && $byTerm;
    $js = collect($byTerm)->map(fn ($l) => $l->take($limit)->map(fn ($r) => [
        'bank' => $r->product->bank->displayName(), 'name' => $r->product->name, 'url' => route('deposits.show', $r->product),
        'rate' => (float) $r->rate, 'eff' => $r->effective_rate === null ? null : (float) $r->effective_rate,
    ])->values());
    $sym = currency_symbol();
@endphp
<div class="{{ $calc ? 'top-rates' : '' }}" id="deposits" @if ($byTerm) x-data="topRates(@js($js), {{ $first }})" @endif>
<section class="card w-card scroll-mt-32" data-reveal>
    @include('widgets._head', ['title' => $w['title'] ?: 'Вклады', 'icon' => 'chart', 'href' => route('deposits.index'), 'more' => $narrow ? null : 'Все вклады'])
    @if (! $byTerm)
        <p class="empty">Ставок по вкладам пока нет.</p>
    @else
        @foreach ($byTerm as $m => $list)
            @php
                $list = $list->take($limit); $eff = fn ($r) => (float) ($r->effective_rate ?? $r->rate);
                $hi = $eff($list->first()); $lo = $eff($list->last()) - 0.9;
            @endphp
            <div x-show="$store.term.m === {{ $m }}" @if ($m !== $first) style="display: none" @endif>
                <ol class="top-list" aria-label="Лучшие ставки на {{ $words[$m] ?? $m.' мес.' }}">
                    @foreach ($list as $i => $r)
                        <li><a href="{{ route('deposits.show', $r->product) }}" class="top-row" :aria-current="pick === {{ $i }} ? 'true' : null" @click="choose($event, {{ $i }})">
                            <span class="top-n tabular muted">{{ $i + 1 }}</span>
                            {{ $r->product->bank->markHtml('!w-9 !h-9 !text-[0.58rem]') }}
                            <span class="min-w-0"><b class="top-name">{{ $r->product->name }}</b><span class="block text-sm muted truncate">{{ $r->product->bank->displayName() }}</span></span>
                            <span class="line-bar" aria-hidden="true"><i style="width: {{ max(6, round(($eff($r) - $lo) / max(0.01, $hi - $lo) * 100)) }}%"></i></span>
                            <span class="top-rate tabular"><b>{{ rate_format($r->effective_rate ?? $r->rate) }}</b>@if ($r->effective_rate !== null)<small class="muted">{{ rate_format($r->rate) }}</small>@endif</span>
                        </a></li>
                    @endforeach
                </ol>
            </div>
        @endforeach
        <p class="text-sm muted mt-4">Крупно — ГЭСВ, мелко — ставка по договору.@if (count($byTerm) > 1) Вклад <span x-text="'на ' + termWord()">на {{ $words[$first] ?? $first.' мес.' }}</span>.@endif @php $upd = collect($byTerm)->flatten()->max('updated_at'); @endphp @if ($upd)Обновлено {{ day_format($upd) }}.@endif</p>
    @endif
</section>
@if ($calc)
    @php $r0 = $byTerm[$first]->first(); $inc = \App\Services\Deposits\Income::calc(1_000_000, $first ?: 12, (float) $r0->rate, $r0->effective_rate === null ? null : (float) $r0->effective_rate); @endphp
    <section id="calc" class="card w-card top-calc scroll-mt-32" data-reveal style="--d:.06s">
        <div>
            <h2 class="w-title">Сколько принесёт</h2>
            <p class="muted mt-1.5" x-text="caption()">{{ $r0->product->name }}, {{ $r0->product->bank->displayName() }}, на {{ $first ? ($words[$first] ?? $first.' мес.') : 'год' }}</p>
        </div>
        <label class="field"><span>Сумма</span>
            <input type="text" inputmode="numeric" class="input tabular font-semibold" value="{{ money_format(1_000_000) }}" :value="money(amount)" @change="setAmount($event)" @focus="$event.target.select()"></label>
        <input type="range" class="range range-fill" min="100000" max="10000000" step="100000" value="1000000" :value="amount" @input="amount = +$event.target.value" :style="'--f:' + fill() + '%'" style="--f: 9%" aria-label="Сумма вклада">
        <div class="plate top-calc-res">
            <p class="muted text-sm">Доход</p>
            <p class="num-card" x-text="'+' + money(income())" aria-live="polite">+{{ money_format($inc) }}</p>
            <p class="flex justify-between gap-3 border-t border-[var(--line)] pt-2.5 text-sm"><span class="muted">Вместе со вкладом</span><b class="tabular" x-text="money(amount + income())">{{ money_format(1_000_000 + $inc) }}</b></p>
        </div>
        <a class="btn btn-primary justify-center" href="{{ route('deposits.show', $r0->product) }}" :href="row().url">Условия вклада</a>
    </section>
@endif
</div>
