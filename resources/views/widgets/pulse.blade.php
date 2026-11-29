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
    {{-- курс валюты --}}
    @if ($show['fx'])
    <a href="{{ route('home') }}#fx" class="card lift pulse-card" data-reveal style="--d:.05s">
        <span class="pulse-label">@if ($fxi){{ $fxi['code'] }} · {{ $fx['provider']->short() }}@else Курсы валют @endif</span>
        @if ($fxi)
            <span class="pulse-num">{{ $num($fxi['unit']) }}<small>{{ $fx['symbol'] }}</small></span>
            <span class="pulse-foot">
                @if ($fxi['delta'] !== null)<span class="pulse-delta {{ $fxi['delta'] > 0 ? 'is-up' : ($fxi['delta'] < 0 ? 'is-down' : '') }}">{{ $fxi['delta'] > 0 ? '▲' : ($fxi['delta'] < 0 ? '▼' : '•') }} {{ $num(abs($fxi['delta'])) }}</span>@endif
                {{ $fxi['name'] }}@if ($fx['date']) · {{ $fx['date']->translatedFormat('j F') }}@endif
            </span>
        @endif
    </a>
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
