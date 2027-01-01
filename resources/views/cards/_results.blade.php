{{-- A33 · Список карт (целиком и как частичный HTML для fetch с X-Partial). A619 · карты плитками с числом линиями; порядок задаёт «В карте важнее всего». --}}
<div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3 px-1 pb-4">
    <p class="font-semibold shrink-0">
        <span class="font-display text-2xl tabular">{{ $offers->count() }}</span>
        <span class="muted">{{ plural($offers->count(), 'карта', 'карты', 'карт') }}</span>
    </p>
    <a href="{{ route('cards.index', $filters->query(['sort' => $filters->sort === 'bank' ? null : 'bank'])) }}" class="pill !py-1.5 !text-sm {{ $filters->sort === 'bank' ? 'is-active' : '' }}"
       @click.prevent="focus('{{ $filters->sort === 'bank' ? 'score' : 'bank' }}')">Сначала надёжные банки</a>
</div>

<div class="{{ $offers->isEmpty() ? '' : 'card-plates' }}">
    @forelse ($offers as $i => $o)
        @include('cards._plate', ['o' => $o, 'i' => $i, 'sort' => $filters->sort])
    @empty
        <div class="card p-12 text-center space-y-4">
            <span class="icon-tile mx-auto">@include('partials.icon', ['i' => 'card'])</span>
            <div>
                @if ($filters->activeCount())
                    <p class="font-display font-bold text-xl">Ничего не нашлось</p>
                    <p class="muted mt-1">Попробуйте убрать часть фильтров — например, систему или банк.</p>
                @else
                    <p class="font-display font-bold text-xl">Карты скоро появятся</p>
                    <p class="muted mt-1"><a class="underline underline-offset-4" href="{{ route('payment-systems.index') }}">Платёжные системы и уровни карт</a></p>
                @endif
            </div>
            @if ($filters->activeCount())<a href="{{ route('cards.index') }}" class="btn btn-primary">Сбросить фильтры</a>@endif
        </div>
    @endforelse
</div>

@if ($offers->isNotEmpty())
    <p class="text-xs faint px-1 pt-4 max-w-2xl">«Оценка Banq» 1–5 считается из опубликованных условий относительно лучших карт рынка: для дебетовых — кэшбэк, стоимость, процент на остаток и возможности; для кредитных — льготный период, ставка, стоимость и кэшбэк. Точные условия — на сайте банка.</p>
@endif
