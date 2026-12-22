{{-- A33 · Марка платёжной системы (стилизованная, без картинок; A54 — или загруженный знак, $altMark — второй вариант). $ps — PaymentSystem, $c — классы размера/цвета. --}}
@php($c = is_string($c ?? null) ? $c : '')@php($s = is_string($s ?? null) ? $s : null){{-- A550 · $c и $s страницы (карта, настройки виджета) не попадают в разметку --}}
@if ($ps->logo){{-- A54 · загруженный в админке знак --}}<img src="{{ local_img(($altMark ?? false) && $ps->logo_alt ? $ps->logo_alt : $ps->logo) }}" alt="{{ $ps->name }}" class="ps-mark ps-logo {{ $c }}" @if ($s) style="{{ $s }}" @endif loading="lazy">
@else
@switch($ps->code)
    @case('VISA')<span class="ps-mark ps-visa {{ $c }}" @if ($s) style="{{ $s }}" @endif aria-label="Visa">VISA</span>@break
    @case('MASTERCARD')<span class="ps-mark ps-mc {{ $c }}" @if ($s) style="{{ $s }}" @endif aria-label="Mastercard"><i></i><i></i></span>@break
    @case('UNIONPAY')<span class="ps-mark ps-up {{ $c }}" @if ($s) style="{{ $s }}" @endif aria-label="UnionPay"><i></i><i></i><i></i></span>@break
    @default<span class="ps-mark ps-text {{ $c }}" @if ($s) style="{{ $s }}" @endif aria-label="{{ $ps->name }}">{{ $ps->mark() }}</span>
@endswitch
@endif
