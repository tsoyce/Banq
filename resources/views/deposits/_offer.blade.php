{{-- A14 · Строка вклада: каталог, страница банка, избранное. $o — App\Services\Deposits\DepositOffer.
     A618 · закрыто — банк, вклад и главное число: доход за выбранный срок или (срок не выбран) ГЭСВ. Раскрыто — ставка по срокам и условия.
     Без JS строка — ссылка на вклад. $max — лучшее значение списка для полосы (не передан — полосы нет). --}}
@php
    $p = $o->product;
    $bank = $o->bank();
    $cmp = ['id' => $p->id, 'code' => \Illuminate\Support\Str::limit($bank->code, 4, ''), 'color' => $bank->brand_color ?? '#8b5cf6', 'name' => $bank->displayName()];
    $f = $filters ?? null;
    $money = $f?->term !== null && $o->income;
    $rateSign = currency_symbol($o->rate->currency);
    $eff = (float) ($o->rate->effective_rate ?? $o->rate->rate);
    $termWord = fn (?int $m) => $m ? ([12 => 'год', 24 => '2 года', 36 => '3 года'][$m] ?? $m.' мес.') : 'любой срок';
    $bar = ($max ?? 0) ? max(4, round(($money ? $o->income : $eff) / $max * 100, 1)) : null;
    $peak = $o->terms ? max(array_map(fn ($t) => $t['effective'] ?? $t['rate'], $o->terms)) : 0;
@endphp
<article class="card dep-row" x-data="{ open: false }" :class="open && 'is-open'" @if (($i ?? 0) < 6) data-reveal style="--d: {{ 0.03 * ($i ?? 0) }}s" @endif>
    <div class="dep-row-top">
        <a href="{{ route('deposits.show', $p) }}" class="dep-row-head group" :aria-expanded="open" @click="if (! $event.metaKey && ! $event.ctrlKey && ! $event.shiftKey) { $event.preventDefault(); open = ! open }">
            {{ $bank->markHtml('!w-11 !h-11 !text-[0.65rem]') }}
            <span class="min-w-0">
                <b class="dep-row-name group-hover:underline underline-offset-4">{{ $p->name }}</b>
                <span class="block text-sm muted">{{ $bank->displayName() }}, {{ mb_strtolower($p->kindEnum()->isSpecial() ? $p->kindEnum()->label() : $p->type->label()) }}@if ($p->state_support), <span class="text-[var(--ok)] font-semibold" title="{{ $p->state_support }}">господдержка</span>@endif
                    @if ($p->hasPenalty()), <span class="text-[var(--bad)] font-semibold" title="{{ $p->earlyLabel() }}">штраф за досрочное</span>@endif</span>
            </span>
        </a>
        <div class="dep-row-sum">
            @if ($money)
                <b class="tabular whitespace-nowrap">+{{ money_format($o->income, $rateSign) }}</b>
                <span class="text-sm muted whitespace-nowrap">{{ $o->rate->effective_rate !== null ? 'ГЭСВ' : 'ставка' }} {{ rate_format($eff) }}</span>
            @else
                <b class="tabular whitespace-nowrap">{{ rate_format($eff) }}</b>
                <span class="text-sm muted whitespace-nowrap">{{ $o->rate->effective_rate !== null ? 'ГЭСВ' : 'ставка' }}@if ($o->rate->term_months), {{ $termWord($o->rate->term_months) }}@endif</span>
            @endif
        </div>
        <button type="button" class="cmp-btn dep-row-cmp" x-data :class="$store.compare.has({{ $p->id }}) && 'is-on'" @click="$store.compare.toggle(@js($cmp))" :aria-pressed="$store.compare.has({{ $p->id }})"
                :title="$store.compare.has({{ $p->id }}) ? 'Убрать из сравнения' : 'Добавить к сравнению'" aria-label="Сравнить: {{ $p->name }}">
            <span x-show="!$store.compare.has({{ $p->id }})">@include('partials.icon', ['i' => 'scale', 'c' => 'w-[18px] h-[18px]'])</span>
            <span x-show="$store.compare.has({{ $p->id }})" x-cloak>@include('partials.icon', ['i' => 'check', 'c' => 'w-[18px] h-[18px]'])</span>
        </button>
        @if ($bar !== null)<span class="line-bar dep-row-bar" aria-hidden="true"><i style="width: {{ $bar }}%"></i></span>@endif
    </div>

    <div class="dep-row-more" x-show="open" x-cloak x-transition.opacity.duration.200ms>
        @if (count($o->terms) > 1)
            <div>
                <h3 class="font-semibold mb-3">Ставка по срокам</h3>
                <ol class="dep-terms">
                    @foreach ($o->terms as $m => $t)
                        @php $v = $t['effective'] ?? $t['rate']; $is = $m === (int) ($f?->term ?? $o->rate->term_months); @endphp
                        <li class="{{ $is ? 'is-on' : '' }}"><b class="tabular">{{ number_format($v, 2, ',', '') }}</b><i style="height: {{ max(8, round($v / $peak * 92)) }}px" aria-hidden="true"></i><span>{{ $termWord($m) }}</span></li>
                    @endforeach
                </ol>
            </div>
        @endif
        <div class="min-w-0">
            <h3 class="font-semibold mb-1">Условия</h3>
            <dl class="dep-facts">
                <div><dt>Минимум</dt><dd>{{ $p->min_amount ? money_format($p->min_amount) : 'не указан' }}</dd></div>
                <div><dt>Пополнять</dt><dd>{{ $p->can_replenish ? 'да' : 'нет' }}</dd></div>
                <div><dt>Снимать часть</dt><dd>{{ $p->can_withdraw ? 'да' : 'нет' }}</dd></div>
                @if ($p->online_opening)<div><dt>Открыть онлайн</dt><dd>да</dd></div>@endif
                @if ($o->rate->effective_rate !== null)<div><dt>Ставка по договору</dt><dd class="tabular">{{ rate_format($o->rate->rate) }}</dd></div>@endif
                @if ($p->interestLabel())<div><dt>Проценты</dt><dd>{{ $p->interestLabel() }}</dd></div>@endif
                @if ($p->earlyLabel())<div><dt>Если забрать раньше</dt><dd class="{{ $p->hasPenalty() ? 'text-[var(--bad)]' : '' }}">{{ $p->earlyLabel() }}</dd></div>@endif
                @if ($p->state_support)<div><dt>Господдержка</dt><dd>{{ $p->state_support }}</dd></div>@endif
            </dl>
            <div class="flex items-center gap-2 mt-4">
                <a href="{{ route('deposits.show', $p) }}" class="btn btn-primary">О вкладе @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>
                @include('partials.fav', ['type' => 'deposit', 'id' => $p->id, 'on' => auth()->user()?->hasFavorite($p)])
            </div>
        </div>
    </div>
</article>
