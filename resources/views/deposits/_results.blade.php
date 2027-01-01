{{-- A14 · Список вкладов (отдаётся и целиком, и как частичный HTML на fetch с заголовком X-Partial).
     A618 · первой ячейкой — вклад, который принесёт больше всего; строки — по доходу за выбранный срок. Без срока доход не сравнить: там ГЭСВ. --}}
@php
    $money = $filters->term !== null;
    $sign = currency_symbol($filters->currency);
    $words = [1 => 'месяц', 3 => '3 месяца', 6 => 'полгода', 12 => 'год', 24 => '2 года', 36 => '3 года'];
    $eff = fn ($o) => (float) ($o->rate->effective_rate ?? $o->rate->rate);
    $top = $offers->sortByDesc(fn ($o) => $money ? [$o->income ?? 0, $eff($o)] : [$eff($o), 0])->first();
    $max = $top ? ($money ? (float) $top->income : $eff($top)) : 0;
    $rest = array_sum($typeCounts) - $offers->count();
@endphp
<section class="card card-ink dep-win" aria-live="polite">
    <p class="text-sm font-semibold opacity-70">{{ $money ? 'Больше всего принесёт' : 'Самая высокая ставка' }}</p>
    @if ($top)
        <p class="dep-win-num tabular">{{ $money ? '+'.money_format($top->income, $sign) : rate_format($eff($top)) }}</p>
        <a href="{{ route('deposits.show', $top->product) }}" class="best-rate-who group">{{ $top->bank()->markHtml('!w-10 !h-10 !text-[0.6rem]') }}
            <span class="min-w-0"><b class="block group-hover:underline underline-offset-4">{{ $top->product->name }}</b>
            <span class="block text-sm opacity-70">{{ $top->bank()->displayName() }}, {{ $money ? 'ГЭСВ '.rate_format($eff($top)) : 'на '.($words[$top->rate->term_months] ?? ($top->rate->term_months ? $top->rate->term_months.' мес.' : 'любой срок')) }}</span></span></a>
    @else
        <p class="dep-win-num">Нет таких</p>
        <p class="opacity-70">Уберите одно из условий или поменяйте срок.</p>
    @endif
</section>

<div class="dep-list">
    <div class="dep-list-head">
        <h2 class="font-display font-bold text-2xl">{{ $offers->count() }} {{ plural($offers->count(), 'вклад', 'вклада', 'вкладов') }}</h2>
        {{-- A36 · лента сортировок без системного скроллбара --}}
        <x-hscroll label="Сортировка" class="flex-1 min-w-[12rem] hscroll-end">
            @foreach (\App\Services\Deposits\DepositFilters::SORTS as $key => $label)
                @continue($key === 'income' && ! $money)
                <a href="{{ route('deposits.index', $filters->query(['sort' => $key === $filters->sortDefault ? null : $key])) }}"
                   class="pill !py-1.5 !text-sm whitespace-nowrap {{ $filters->sort === $key ? 'is-active' : '' }}"
                   @click.prevent="$refs.sort.value = '{{ $key }}'; changed()">{{ $label }}</a>
            @endforeach
        </x-hscroll>
    </div>

    <div class="grid gap-2.5">
        @forelse ($offers as $i => $o)
            @include('deposits._offer', ['o' => $o, 'i' => $i, 'max' => $max])
        @empty
            <div class="card dep-none">
                <canvas data-lines="none" data-s="9" aria-hidden="true"></canvas>
                <div>
                    <p class="font-display font-bold text-xl">Ничего не нашлось</p>
                    <p class="muted mt-1">Попробуйте другой срок или разрешите себе не снимать деньги.</p>
                    <a href="{{ route('deposits.index', $filters->termDefault ? ['term' => 'all'] : []) }}" class="btn btn-primary mt-4">Показать все вклады</a>
                </div>
            </div>
        @endforelse
    </div>

    @if ($offers->isNotEmpty())
        <p class="text-sm muted px-1 pt-4 max-w-3xl">
            @if ($rest > 0 && $filters->termDefault && $money)Ещё {{ $rest }} {{ plural($rest, 'вклад', 'вклада', 'вкладов') }} не подходят под сумму, срок или условия. <a href="{{ route('deposits.index', ['term' => 'all']) }}" class="underline underline-offset-4">Показать все</a>. @endif
            Доход считаем по ГЭСВ, а если банк её не публикует, по ставке договора и порядку начисления процентов. Точные условия смотрите на сайте банка.
        </p>
    @endif
</div>
