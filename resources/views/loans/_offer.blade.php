{{-- A84 · Строка каталога кредитов. $o — App\Services\Loans\LoanOffer (с расчётом под сумму и срок), $term — срок расчёта, $first — подсветить лидера. --}}
@php
    $l = $o->loan;
    $bank = $l->bank;
    $q = array_filter(($calcQuery ?? []) + ['from' => $offerFrom ?? null]);
    $href = route('loans.show', $l).($q ? '?'.http_build_query($q) : '');
    $sign = $l->sign();
@endphp
<article class="card lift loan-offer {{ ($first ?? false) ? 'is-first' : '' }} {{ $o->fits ? '' : 'is-off' }}" @if (($i ?? 0) < 6) data-reveal style="--d: {{ 0.03 * ($i ?? 0) }}s" @endif>
    <a href="{{ $href }}" class="loan-mark" style="--c: {{ $l->accent() }}" aria-hidden="true" tabindex="-1">
        <span class="bank-mark !w-12 !h-12 !text-[0.66rem]" style="--c: {{ $bank->brand_color ?? 'var(--brand-1)' }}">{{ $bank->mark() }}</span>
        <span class="loan-kind-ico">@include('partials.icon', ['i' => $l->kind->icon(), 'c' => 'w-3.5 h-3.5'])</span>
    </a>

    <div class="min-w-0 space-y-2">
        <a href="{{ $href }}" class="group block">
            <span class="flex items-center gap-2 flex-wrap">
                <span class="font-semibold text-[1.05rem] group-hover:underline underline-offset-4 decoration-2 decoration-[var(--brand-1)]">{{ $l->name }}</span>
                @if ($first ?? false)<span class="chip !bg-[var(--ink)] !text-[var(--ink-text)] !py-0.5">лидер</span>@endif
            </span>
            <span class="block text-sm muted truncate">{{ $bank->displayName() }} · {{ $l->kind->label() }}@if ($l->isBusiness()) · для бизнеса@endif @if ($l->program) · {{ $l->program }}@endif</span>
        </a>
        <div class="flex flex-wrap gap-1.5">
            <span @class(['feat', 'on' => $l->collateral === 'none'])>@include('partials.icon', ['i' => $l->collateral === 'none' ? 'check' : 'key', 'c' => 'w-3.5 h-3.5']) {{ mb_strtolower(\App\Models\Loan::COLLATERAL[$l->collateral] ?? '') }}</span>
            @if (! $l->income_proof)<span class="feat on">@include('partials.icon', ['i' => 'check', 'c' => 'w-3.5 h-3.5']) без справок</span>@endif
            @if ($l->online)<span class="feat on">@include('partials.icon', ['i' => 'phone', 'c' => 'w-3.5 h-3.5']) онлайн</span>@endif
            @if ($l->down_payment !== null)<span class="feat">взнос от {{ percent_format($l->down_payment) }}</span>@endif
            @if ($l->decision_time)<span class="feat">@include('partials.icon', ['i' => 'clock', 'c' => 'w-3.5 h-3.5']) {{ $l->decision_time }}</span>@endif
        </div>
        <div class="key-nums pt-1">
            @foreach ($l->keyFigures() as [$figLabel, $figValue, $figHi])
                <div><b class="{{ $figHi ? 'text-grad' : '' }}">{{ $figValue }}</b><span>{{ $figLabel }}</span></div>
            @endforeach
        </div>
    </div>

    <div class="loan-pay">
        @if ($o->payment !== null)
            <span class="loan-pay-label">платёж в месяц</span>
            <b class="font-display tabular">{{ money_format($o->payment, $sign) }}</b>
            <span class="text-xs muted tabular">переплата {{ money_short($o->overpayment, $sign) }}@if ($term ?? null) за {{ \App\Models\Loan::months($term) }}@endif</span>
        @elseif (! $o->fits)
            <span class="loan-pay-label">не подходит</span>
            <span class="text-sm muted">сумма {{ $l->amountLabel() }}, срок {{ $l->termLabel() }}</span>
        @else
            <span class="loan-pay-label">платёж</span>
            <span class="text-sm muted">ставка не указана</span>
        @endif
    </div>

    <div class="loan-actions">
        <span class="inline-flex items-center gap-2 mr-1" title="Оценка Banq — из данных, относительно рынка">
            <span class="font-display font-bold text-2xl tabular leading-none">{{ score_format($o->score) }}</span>
            <span class="text-[11px] muted leading-tight">оценка<br>Banq</span>
        </span>
        <span class="flex items-center gap-2">
            @include('partials.fav', ['type' => 'loan', 'id' => $l->id, 'on' => auth()->user()?->hasFavorite($l), 'wide' => false])
            @include('partials.compare-toggle', ['type' => 'loans', 'item' => $l])
            <a href="{{ $href }}" class="btn btn-primary !px-4" aria-label="Подробнее">@include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>
        </span>
    </div>
</article>
