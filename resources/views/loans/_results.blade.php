{{-- A84 · Список кредитов (целиком и как частичный HTML для fetch с X-Partial). --}}
<div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3 px-1 pb-4">
    <p class="font-semibold shrink-0">
        <span class="font-display text-2xl tabular">{{ $offers->count() }}</span>
        <span class="muted">{{ plural($offers->count(), 'программа', 'программы', 'программ') }}</span>
    </p>
    <x-hscroll label="Сортировка" class="flex-1 min-w-[12rem] hscroll-end">
        @foreach (\App\Services\Loans\LoanFilters::SORTS as $key => $label)
            <a href="{{ route('loans.index', $filters->query(['sort' => $key === 'score' ? null : $key])) }}"
               class="pill !py-1.5 !text-sm whitespace-nowrap {{ $filters->sort === $key ? 'is-active' : '' }}"
               @click.prevent="$refs.sort.value = '{{ $key }}'; changed()">{{ $label }}</a>
        @endforeach
    </x-hscroll>
</div>

@php $calcQuery = array_filter(['amount' => $filters->amount ? (int) $filters->amount : null, 'term' => $filters->term]); @endphp
<div class="grid gap-3">
    @forelse ($offers as $i => $o)
        @include('loans._offer', ['o' => $o, 'first' => $i === 0 && $filters->sort === 'score' && $o->fits, 'i' => $i, 'term' => $calcTerm, 'calcQuery' => $calcQuery])
    @empty
        <div class="card p-12 text-center space-y-4">
            <span class="icon-tile mx-auto">@include('partials.icon', ['i' => 'loan'])</span>
            <div>
                @if ($filters->activeCount())
                    <p class="font-display font-bold text-xl">Ничего не нашлось</p>
                    <p class="muted mt-1">{{ $filters->explicitCalc() ? 'Под эту сумму и срок программ нет — попробуйте изменить их или убрать часть фильтров.' : 'Попробуйте убрать часть фильтров — например, банк или «без залога».' }}</p>
                @else
                    <p class="font-display font-bold text-xl">Кредиты скоро появятся</p>
                    <p class="muted mt-1">Мы оцифровываем кредитные программы банков {{ country()?->genitive() }}.</p>
                @endif
            </div>
            @if ($filters->activeCount())<a href="{{ route('loans.index', array_filter(['audience' => $filters->audienceParam()])) }}" class="btn btn-primary">Сбросить фильтры</a>@endif
        </div>
    @endforelse
</div>

@if ($offers->isNotEmpty())
    <p class="text-xs faint px-1 pt-4 max-w-2xl">Платёж — аннуитет по минимальной ставке программы, без страховок и комиссий; реальная ставка зависит от вас и банка. Полная стоимость — ГЭСВ. «Оценка Banq» 1–5 — ставка, ГЭСВ, сумма, срок и простота получения относительно программ того же вида. Точные условия — на сайте банка.</p>
@endif
