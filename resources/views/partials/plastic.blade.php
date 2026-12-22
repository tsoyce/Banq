{{-- A33 · Пластиковая карта. $card — App\Models\Card; $tilt — объёмный наклон за курсором; $c — доп. классы. --}}
@php
    $c = is_string($c ?? null) ? $c : ''; // A550 · @include видит переменные страницы: $c в цикле — сама карта, её JSON уходил в class (12 КБ на карту)
    $net = $card->networks()->first();
    $metal = $card->format !== 'virtual' ? \App\Support\Reference\CardMaterials::tone($card->material) : null; // A246
    $face = $metal && ! $card->color ? "linear-gradient(135deg, color-mix(in srgb, {$metal} 70%, #fff) 0%, {$metal} 45%, color-mix(in srgb, {$metal} 60%, #000) 100%)" : $card->face();
    // A540 · тёмная карта — матовая: светлота лицевого цвета (банк или карта); металл и картинка — свои материалы
    $hex = ltrim((string) ($card->color ?: $card->bank?->brand_color ?: ''), '#');
    $dark = ! $metal && strlen($hex) === 6 && ctype_xdigit($hex)
        && (0.2126 * hexdec(substr($hex, 0, 2)) + 0.7152 * hexdec(substr($hex, 2, 2)) + 0.0722 * hexdec(substr($hex, 4, 2))) < 48;
    $tierName = ($net['tier'] ?? null) ? trim(\Illuminate\Support\Str::after($net['tier']->name, $net['system']->name)) : null; // A120: карта без платёжной системы (Kaspi Gold) — без строки уровня
@endphp
<div class="plastic {{ $card->format === 'virtual' ? 'is-virtual' : '' }} {{ $card->image ? 'has-image' : '' }} {{ $metal ? 'is-metal' : '' }} {{ $dark ? 'is-matte' : '' }} {{ $c ?? '' }}" style="--face: {{ $face }}" @if ($tilt ?? false) x-data x-tilt data-tilt="14" @endif role="img"
     aria-label="{{ $card->name }} — {{ $card->bank?->displayName() }}{{ $net ? ', '.($net['tier']?->name ?? $net['system']->name) : '' }}">
    @if ($card->image){{-- A245 · загруженная картинка карты вместо рисунка --}}
    <img class="plastic-img" src="{{ local_img($card->image) }}" {{ img_attrs($card->image, '(min-width: 640px) 420px, 90vw') }} alt="" loading="lazy" decoding="async">
    @else
    <div class="plastic-in">
        <div class="plastic-top">
            <div class="min-w-0">
                <div class="plastic-bank truncate">{{ $card->bank?->displayName() }}</div>
                <div class="plastic-kind">{{ $card->kind?->label() }}</div>
            </div>
            @if ($card->hasFeature('contactless') || $card->format !== 'virtual')
                <svg class="plastic-nfc" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M8.5 16.4a5 5 0 0 1 7 0M5 12.9a10 10 0 0 1 14 0M1.4 9.3a15 15 0 0 1 21.2 0"/></svg>
            @endif
        </div>
        <div class="plastic-mid">
            @if ($card->format !== 'virtual')<span class="plastic-chip" aria-hidden="true"></span>@endif
            <span class="plastic-num">•••• {{ str_pad((string) (($card->id * 7919) % 10000), 4, '0', STR_PAD_LEFT) }}</span>
        </div>
        <div class="plastic-bottom">
            <div class="min-w-0">
                <div class="plastic-name">{{ $card->name }}</div>
                @if ($tierName)<div class="plastic-tier">{{ $tierName }}</div>@endif
            </div>
            @if ($net)@include('partials.ps-mark', ['ps' => $net['system'], 'c' => '', 's' => 'font-size: 7.5cqi'])@endif
        </div>
    </div>
@endif
</div>
