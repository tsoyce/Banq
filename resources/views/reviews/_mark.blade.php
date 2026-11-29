{{-- A90 · Знак предмета отзыва: у банка и продуктов — марка банка, у платёжной системы — её знак. $m — модель, $type. --}}
@if ($type === 'payment_system')
    <span class="bank-mark !bg-[var(--card-2)] text-[22px]">@include('partials.ps-mark', ['ps' => $m, 's' => null, 'c' => null])</span>
@else
    @php($b = $type === 'bank' ? $m : $m->bank)
    <span class="bank-mark" style="--c: {{ $b?->brand_color ?? 'var(--brand-1)' }}">{{ $b?->mark() }}</span>
@endif
