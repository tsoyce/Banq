{{-- A87 · Вставка «кредит» в тексте публикации. --}}
<a href="{{ route('loans.show', $loan) }}" class="embed">
    <span class="bank-mark embed-mark" style="--c: {{ $loan->bank?->brand_color ?? 'var(--brand-1)' }}">{{ $loan->bank?->mark() }}</span>
    <span class="embed-main"><span class="embed-kind">Кредит · {{ $loan->kind->label() }}</span><b class="embed-title">{{ $loan->name }}</b>
        <span class="embed-sub">{{ $loan->bank?->displayName() }} · {{ $loan->amountLabel() }} · {{ $loan->termLabel() }}</span></span>
    <span class="embed-figure"><span class="embed-kind">ставка</span><b class="tabular">{{ $loan->rate_from !== null ? 'от '.rate_format($loan->rate_from) : $loan->rateLabel() }}</b></span>
    <span class="embed-go" aria-hidden="true">→</span>
</a>
