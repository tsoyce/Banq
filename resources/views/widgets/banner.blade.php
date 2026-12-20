{{-- A62 · Большой баннер: свой крупный блок (заголовок, текст, кнопка), фон — градиент, «чернила», пастель или картинка. --}}
@php
    $tone = $s['tone'] ?? 'brand';
    $img = $s['image'] ?? '';
    $tag = filled($s['url'] ?? '') ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($tag === 'a') href="{{ $s['url'] }}" @endif class="card big-banner is-{{ $tone }} {{ $tag === 'a' ? 'lift' : '' }} {{ $narrow ? 'is-narrow' : '' }}" data-reveal
    @if ($tone === 'image' && $img) style="--img: url('{{ e($img) }}')" @endif>
    <span class="bb-orb" aria-hidden="true"></span>
    <span class="bb-body">
        @if (filled($s['kicker'] ?? ''))<span class="bb-kicker">{{ $s['kicker'] }}</span>@endif
        <span class="bb-title">{{ $w['title'] ?: 'Заголовок баннера' }}</span>
        @if (filled($s['text'] ?? ''))<span class="bb-text">{{ $s['text'] }}</span>@endif
        @if ($tag === 'a' && filled($s['button'] ?? ''))<span class="bb-btn">{{ $s['button'] }} @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</span>@endif
    </span>
    @if ($img && $tone !== 'image')<img src="{{ $img }}" {{ img_attrs($img, '(min-width: 1024px) 480px, 90vw') }} alt="" class="bb-art" loading="lazy">@endif
</{{ $tag }}>
