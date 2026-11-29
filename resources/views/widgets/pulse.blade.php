{{-- A62 · «Большие цифры»: пульс рынка выбранной страны — одна крупная цифра на карточку (DESIGN §1). --}}
@php
    $best = $d['best'] ?? null; $fxi = $d['fxItem'] ?? null; $fx = $d['fx'] ?? null;
    $num = fn ($v, $dec = 2) => number_format((float) $v, $dec, ',', ' ');
    // A68 · пустые цифры («—», «0 банков») не показываем: страна без данных получает только то, что есть
    $show = ['best' => (bool) $best, 'fx' => (bool) $fxi, 'banks' => ($d['banks'] ?? 0) > 0, 'cards' => ($d['cards'] ?? 0) > 0];
    $count = count(array_filter($show));
@endphp
@if ($count === 0)
<section class="card pulse-empty" data-reveal>
    <span class="icon-tile">@include('partials.icon', ['i' => 'chart'])</span>
    <div class="min-w-0">
        <p class="font-display font-bold text-xl">Каталог банков {{ country()?->genitive() }} собирается</p>
        <p class="muted text-sm mt-1">Ставки, карты и курсы появятся здесь, как только данные будут загружены. Пока — новости и обзоры в журнале.</p>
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
        <span class="pulse-foot">@if ($best)<span class="bank-mark !w-7 !h-7 !text-[0.5rem]" style="--c: {{ $best->product->bank->brand_color ?? 'var(--brand-1)' }}">{{ \Illuminate\Support\Str::limit($best->product->bank->code, 4, '') }}</span> {{ $best->product->bank->displayName() }} · {{ mb_strtolower($best->product->type->label()) }}@endif</span>
    </a>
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
