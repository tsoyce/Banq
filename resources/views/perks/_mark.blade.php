{{-- A307 · Знак плюшки: логотип на белом круге или буквы на градиенте вида. $perk, $c — доп. классы. --}}
<span class="perk-mark is-{{ $perk->kind }} {{ $perk->logo ? 'has-logo' : '' }} {{ $c ?? '' }}" title="{{ $perk->name }}">
    @if ($perk->logoUrl())<img src="{{ $perk->logoUrl() }}" {{ img_attrs($perk->logoUrl(), '96px') }} alt="" loading="lazy" decoding="async">@else{{ $perk->initials() }}@endif
</span>
