{{-- A24 · Справа от формы банка. A240 · все продукты банка вкладками: карты, вклады, пакеты, кредиты — открыть, добавить, весь список. --}}
@php
    $sign = currency_symbol($bank->country?->currency);
    $tabs = [
        'cards' => ['label' => 'Карты', 'add' => 'Карта', 'items' => $bank->cards()->orderBy('sort')->orderBy('name')->get()],
        'deposits' => ['label' => 'Вклады', 'add' => 'Вклад', 'items' => $bank->depositProducts()->withCount('currentRates')->withMax('currentRates as best', 'rate')->orderBy('name')->get()],
        'packages' => ['label' => 'Пакеты', 'add' => 'Пакет', 'items' => $bank->servicePackages()->orderBy('sort')->orderBy('name')->get()],
        'loans' => ['label' => 'Кредиты', 'add' => 'Кредит', 'items' => $bank->loans()->orderBy('name')->get()],
    ];
    $first = collect($tabs)->filter(fn ($t) => $t['items']->isNotEmpty())->keys()->first() ?? 'cards';
@endphp
<section class="card p-5" x-data="{ tab: @js($first) }">
    <div class="flex items-center gap-3 mb-4">
        {{ $bank->markHtml('!w-11 !h-11 !text-[0.62rem]') }}
        <div class="min-w-0">
            <h2 class="font-display font-bold text-lg leading-tight truncate">Продукты банка</h2>
            <p class="faint text-xs">{{ collect($tabs)->sum(fn ($t) => $t['items']->count()) }} всего</p>
        </div>
    </div>

    <div class="flex gap-1 p-1 rounded-xl bg-[var(--card-2)] mb-3 overflow-x-auto" role="tablist">
        @foreach ($tabs as $key => $t)
            <button type="button" role="tab" class="flex-1 whitespace-nowrap rounded-lg px-3 py-1.5 text-sm font-semibold transition"
                    :class="tab === @js($key) ? 'bg-[var(--card)] shadow-sm' : 'muted hover:text-[var(--text)]'" :aria-selected="tab === @js($key)" @click="tab = @js($key)">
                {{ $t['label'] }} <span class="faint tabular font-normal">{{ $t['items']->count() }}</span>
            </button>
        @endforeach
    </div>

    @foreach ($tabs as $key => $t)
        <div x-show="tab === @js($key)" @if ($key !== $first) x-cloak @endif role="tabpanel">
            <div class="divide-y divide-[var(--line)] max-h-[26rem] overflow-y-auto -mx-2 px-2">
                @forelse ($t['items'] as $p)
                    <a href="{{ route('admin.resource.edit', [$key, $p->id]) }}" class="flex items-center gap-3 py-2.5 hover:bg-[var(--card-2)] -mx-2 px-2 rounded-lg">
                        @switch($key)
                            @case('cards')
                                <span class="w-9 h-6 rounded-md shrink-0" style="background: {{ $p->swatch() }}"></span>
                                <span class="flex-1 min-w-0"><span class="font-semibold block truncate">{{ $p->name }}</span><span class="faint text-xs">{{ $p->kind?->label() }} · {{ mb_strtolower($p->audience?->label() ?? '') }}{{ $p->is_active ? '' : ' · скрыта' }}</span></span>
                                <b class="tabular text-sm whitespace-nowrap">{{ $p->feeLabel() }}</b>
                                @break
                            @case('deposits')
                                <span class="flex-1 min-w-0"><span class="font-semibold block truncate">{{ $p->name }}</span><span class="faint text-xs">{{ $p->type->label() }} · ставок {{ $p->current_rates_count }}{{ $p->is_active ? '' : ' · скрыт' }}</span></span>
                                <b class="tabular">{{ rate_format($p->best) }}</b>
                                @break
                            @case('packages')
                                <span class="flex-1 min-w-0"><span class="font-semibold block truncate">{{ $p->name }}</span><span class="faint text-xs">{{ $p->segmentLabel() }}{{ $p->is_active ? '' : ' · скрыт' }}</span></span>
                                <b class="tabular text-sm whitespace-nowrap">{{ $p->monthly_fee === null ? '—' : money_format((float) $p->monthly_fee, $sign).'/мес' }}</b>
                                @break
                            @case('loans')
                                <span class="flex-1 min-w-0"><span class="font-semibold block truncate">{{ $p->name }}</span><span class="faint text-xs">{{ $p->kind?->label() }}{{ $p->is_active ? '' : ' · скрыт' }}</span></span>
                                <b class="tabular text-sm whitespace-nowrap">{{ $p->rateLabel() }}</b>
                                @break
                        @endswitch
                    </a>
                @empty
                    <p class="muted text-sm py-4">Пока нет.</p>
                @endforelse
            </div>
            <div class="flex flex-wrap items-center gap-2 pt-3 mt-2 border-t border-[var(--line)]">
                <a href="{{ route('admin.resource.create', [$key, 'bank' => $bank->id]) }}" class="btn btn-ghost !py-1.5 text-sm">@include('partials.icon', ['i' => 'plus', 'c' => 'w-4 h-4']) {{ $t['add'] }}</a>
                @if ($t['items']->isNotEmpty())
                    <a href="{{ route('admin.resource.index', [$key, 'bank' => $bank->id]) }}" class="btn btn-ghost !py-1.5 text-sm ml-auto">Списком @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>
                @endif
            </div>
        </div>
    @endforeach
</section>
<section class="card p-5 text-sm space-y-2">
    <a class="flex items-center gap-2 hover:underline" href="{{ route('admin.ratings.edit', $bank) }}">@include('partials.icon', ['i' => 'star', 'c' => 'w-4 h-4']) Авторская оценка и данные для рейтинга</a>
    <a class="flex items-center gap-2 hover:underline" href="{{ route('admin.exchange.export', ['entities' => ['banks', 'cards', 'service_packages', 'loans', 'deposit_products', 'deposit_rates'], 'country' => $bank->country?->code, 'format' => 'json']) }}">@include('partials.icon', ['i' => 'download', 'c' => 'w-4 h-4']) Выгрузить данные страны банка (JSON)</a>
</section>
