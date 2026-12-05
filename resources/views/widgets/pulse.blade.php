{{-- A62 · «Большие цифры»: пульс рынка выбранной страны — одна крупная цифра на карточку (DESIGN §1). --}}
@php
    $best = $d['best'] ?? null; $fxi = $d['fxItem'] ?? null; $fx = $d['fx'] ?? null;
    $num = fn ($v, $dec = 2) => number_format((float) $v, $dec, ',', ' ');
    // A68 · пустые цифры («—», «0 банков») не показываем: страна без данных получает только то, что есть
    $mis = $d['macroItems'] ?? []; // A293 · ставка и инфляция вместо курса
    $show = ['best' => (bool) $best, 'macro' => (bool) $mis, 'fx' => (bool) $fxi, 'banks' => ($d['banks'] ?? 0) > 0, 'cards' => ($d['cards'] ?? 0) > 0];
    $count = count(array_filter($show));
@endphp
@if ($count === 0)
<section class="card pulse-empty" data-reveal>
    <span class="icon-tile">@include('partials.icon', ['i' => 'chart'])</span>
    <div class="min-w-0">
        <p class="font-display font-bold text-xl">Каталог банков {{ country()?->genitive() }} собирается</p>
    </div>
    <a href="{{ route('blog.index') }}" class="btn btn-ghost shrink-0">Журнал @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>
</section>
@else
<section class="pulse" data-count="{{ $count }}" aria-label="{{ $w['title'] ?: 'Пульс рынка' }}">
    {{-- лучшая ставка по вкладу --}}
    @if ($show['best'])
    <a href="{{ $best ? route('deposits.show', $best->product) : route('deposits.index') }}" class="card card-ink lift pulse-card" data-reveal>
        <span class="pulse-label">Лучшая ставка по вкладу</span>
        <span class="pulse-num"><span x-data x-count="{{ number_format((float) $best->rate, 2, '.', '') }}">{{ $num($best->rate) }}</span><small>%</small></span>
        <span class="pulse-foot">@if ($best){{ $best->product->bank->markHtml('!w-7 !h-7 !text-[0.5rem]') }} {{ $best->product->bank->displayName() }} · {{ mb_strtolower($best->product->type->label()) }}@endif</span>
    </a>
    @endif
    {{-- A293 · ставка ЦБ и инфляция: та же живая карточка, что у курса (fxPulse) — листает показатели --}}
    @if ($show['macro'])
    @php $mc = $d['macro']; $n = count($mis); $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ','); @endphp
    <div class="card lift pulse-card fx-pulse macro-pulse" data-reveal style="--d:.05s" role="group" aria-roledescription="карусель" aria-label="Ставка и инфляция"
         x-data="fxPulse({{ $n }}, 5)" data-live="0" :data-live="1" @mouseenter="hold(true)" @mouseleave="hold(false)" @focusin="hold(true)" @focusout="hold(false)"
         @touchstart.passive="touch($event)" @touchend="swipe($event)" @click="tap($event)">
        <div class="fx-pulse-head">
            <span class="pulse-label">{{ $n > 1 ? ($mc['source'] ?: 'Ставка и инфляция') : $mis[0]['label'].($mc['source'] ? ' · '.$mc['source'] : '') }}</span>{{-- на телефоне длинная подпись ломалась в три строки --}}
            @if ($n > 1)
            <span class="fx-pulse-dots">
                @foreach ($mis as $k => $i)<button type="button" class="fx-pulse-dot" :class="cur === {{ $k }} && 'is-on'" @click.stop="go({{ $k }})" aria-label="{{ $i['label'] }}" @if ($k === 0) aria-current="true" @endif :aria-current="cur === {{ $k }}"></button>@endforeach
            </span>
            @endif
        </div>
        <div class="fx-pulse-stage" aria-live="polite">
            @foreach ($mis as $k => $i)
            @php
                $dl = $i['delta'];
                // инфляция: рост — плохо (красный); ставка — без оценки
                $tone = $dl && $i['key'] === 'inflation' ? ($dl > 0 ? 'is-down' : 'is-up') : '';
                $target = $i['key'] === 'inflation' ? ($mc['items']['inflation_target'] ?? null) : null;
            @endphp
            <div class="fx-pulse-slide" :class="cur === {{ $k }} ? 'is-on' : (prev === {{ $k }} ? 'is-off' : '')" @if ($k > 0) aria-hidden="true" @endif :aria-hidden="cur !== {{ $k }}">
                @if ($n > 1)
                <span class="fx-pulse-code">
                    @if ($i['url'])<a href="{{ $i['url'] }}" target="_blank" rel="noopener" class="hover:underline underline-offset-4">{{ $i['label'] }}</a>@else{{ $i['label'] }}@endif
                </span>
                @endif
                <span class="pulse-num">{{ $pct($i['value']) }}<small>%</small></span>
                <span class="pulse-foot">
                    @if ($dl)<span class="pulse-delta {{ $tone }}">{{ $dl > 0 ? '▲' : '▼' }} {{ $pct(abs($dl)) }}</span>@endif
                    <span>
                        @if ($i['monthly']){{ \Illuminate\Support\Str::ucfirst($i['date']->translatedFormat('F')) }}, год к году @else {{ $i['key'] === 'key_rate' ? 'с' : 'на' }} {{ $i['date']->translatedFormat('j F Y') }} @endif
                        @if ($target) · цель {{ $pct($target['value']) }}% @endif
                    </span>
                    @if ($i['next'] && abs($i['next']['value'] - $i['value']) >= 0.001)<span>· с {{ $i['next']['date']->translatedFormat('j F') }} — {{ $pct($i['next']['value']) }}%</span>@endif
                </span>
            </div>
            @endforeach
        </div>
    </div>
    @endif
    {{-- курс валюты · A160: живая карточка — листает валюты табло (флаг, курс, изменение), пауза при наведении,
         клик/свайп/точки — следующая. Без JS видна первая (USD). --}}
    @if ($show['fx'])
    @php $fxs = $d['fxItems'] ?? [$fxi]; $n = count($fxs); @endphp
    <div class="card lift pulse-card fx-pulse" data-reveal style="--d:.05s" role="group" aria-roledescription="карусель" aria-label="Курсы валют {{ $fx['provider']->short() }}"
         x-data="fxPulse({{ $n }}, 4)" data-live="0" :data-live="1" @mouseenter="hold(true)" @mouseleave="hold(false)" @focusin="hold(true)" @focusout="hold(false)"
         @touchstart.passive="touch($event)" @touchend="swipe($event)" @click="tap($event)">
        <div class="fx-pulse-head">
            <a href="{{ route('home') }}#fx" class="pulse-label fx-pulse-all" @click.stop title="Все курсы">Курсы · {{ $fx['provider']->short() }} @include('partials.icon', ['i' => 'arrow', 'c' => 'w-3 h-3'])</a>
            @if ($n > 1)
            <span class="fx-pulse-dots">
                @foreach ($fxs as $k => $i)<button type="button" class="fx-pulse-dot" :class="cur === {{ $k }} && 'is-on'" @click.stop="go({{ $k }})" aria-label="{{ $i['code'] }}" @if ($k === 0) aria-current="true" @endif :aria-current="cur === {{ $k }}"></button>@endforeach
            </span>
            @endif
        </div>
        <div class="fx-pulse-stage" aria-live="polite">
            @foreach ($fxs as $k => $i)
            @php $dl = $i['delta'] !== null ? $i['delta'] / max(1, $i['nominal']) : null; @endphp
            <div class="fx-pulse-slide" :class="cur === {{ $k }} ? 'is-on' : (prev === {{ $k }} ? 'is-off' : '')" @if ($k > 0) aria-hidden="true" @endif :aria-hidden="cur !== {{ $k }}">
                <span class="fx-pulse-code"><span class="fx-flag">@if ($i['flag'])@include('partials.flag', ['code' => $i['flag'], 'round' => true, 'c' => 'w-full h-full'])@else{{ $i['symbol'] }}@endif</span>{{ $i['code'] }}</span>
                <span class="pulse-num">{{ $num($i['unit']) }}<small>{{ $fx['symbol'] }}</small></span>
                <span class="pulse-foot">
                    @if ($dl !== null)<span class="pulse-delta {{ $dl > 0 ? 'is-up' : ($dl < 0 ? 'is-down' : '') }}" @if ($i['pct'] !== null) title="{{ ($dl >= 0 ? '+' : '−').$num(abs($i['pct'])) }}%" @endif>{{ $dl > 0 ? '▲' : ($dl < 0 ? '▼' : '•') }} {{ $dl == 0 ? 'без изменений' : $num(abs($dl)) }}</span>@endif
                    <span>{{ $i['name'] }}@if (! empty($i['since']) && $dl) · к {{ $i['since']->translatedFormat('j F') }}@elseif ($fx['date']) · {{ $fx['date']->translatedFormat('j F') }}@endif</span>
                </span>
            </div>
            @endforeach
        </div>
    </div>
    @endif
    {{-- банки и продукты --}}
    @if ($show['banks'])
    <a href="{{ route('banks.index') }}" class="card lift pulse-card" data-reveal style="--d:.1s">
        <span class="pulse-label">Банки {{ country()?->genitive() }}</span>
        <span class="pulse-num"><span x-data x-count="{{ $d['banks'] ?? 0 }}">{{ $d['banks'] ?? 0 }}</span></span>
        <span class="pulse-foot">{{ $d['products'] ?? 0 }} {{ plural($d['products'] ?? 0, 'продукт', 'продукта', 'продуктов') }} в каталоге@if (! empty($d['reviews'])) · {{ $d['reviews'] }} {{ plural($d['reviews'], 'отзыв', 'отзыва', 'отзывов') }}@endif</span>
    </a>
    @endif
    {{-- карты --}}
    @if ($show['cards'])
    <a href="{{ route('cards.index') }}" class="card card-soft lift pulse-card" data-reveal style="--d:.15s">
        <span class="pulse-label">{{ $d['cashback'] ? 'Кэшбэк по картам до' : 'Карты в каталоге' }}</span>
        <span class="pulse-num">@if ($d['cashback']){{ rtrim(rtrim(number_format((float) $d['cashback'], 1, ',', ''), '0'), ',') }}<small>%</small>@else{{ $d['cards'] ?? 0 }}@endif</span>
        <span class="pulse-foot">{{ $d['cards'] ?? 0 }} {{ plural($d['cards'] ?? 0, 'карта', 'карты', 'карт') }} · дебетовые и кредитные</span>
    </a>
    @endif
</section>
@endif
