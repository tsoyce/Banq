{{-- A62 · Разделы продуктов большими плитками: вклады, карты, пакеты услуг, платёжные системы, кредиты (A84 — живая плитка).
     A531–A532 · плитки живые: у карт — стопка лучших по кэшбэку (веером при наведении), у вкладов — столбики топ-ставок,
     у пакетов — самый дешёвый, у систем — их знаки, у кредитов — ставка от. Нет данных — прежняя подпись. --}}
@php
    $topCards = $d['topCards'] ?? collect();
    $rates = $d['rates'] ?? [];
    $cheap = $d['cheapest'] ?? null;
    $sysList = $d['systemList'] ?? collect();
    $tiles = [
        ['card', 'Карты', $d['cards'] ? $d['cards'].' '.plural($d['cards'], 'карта', 'карты', 'карт') : 'Дебетовые и кредитные', route('cards.index'), 'is-big card-soft', 'cards'],
        ['piggy', 'Вклады', $d['deposits'] ? $d['deposits'].' '.plural($d['deposits'], 'вклад', 'вклада', 'вкладов').' в '.$d['banks'].' '.plural($d['banks'], 'банке', 'банках', 'банках') : 'Ставки и доход', route('deposits.index'), '', 'deposits'],
        ['gift', 'Пакеты услуг', $d['packages'] ? $d['packages'].' '.plural($d['packages'], 'пакет', 'пакета', 'пакетов') : 'Тарифы обслуживания', route('packages.index'), '', 'packages'],
        ['globe', 'Платёжные системы', $d['systems'].' '.plural($d['systems'], 'система', 'системы', 'систем').' и уровни карт', route('payment-systems.index'), '', 'systems'],
        ['loan', 'Кредиты', ($d['loans'] ?? 0) ? $d['loans'].' '.plural($d['loans'], 'программа', 'программы', 'программ') : 'Ставки, платёж и переплата', route('loans.index'), '', 'loans'], // A84
        ['star', 'Рейтинги', 'По открытым данным, от автора и от людей', route('ratings'), '', 'ratings'], // A617
        ['bank', 'Банки', $d['banks'].' '.plural($d['banks'], 'банк', 'банка', 'банков').' страны', route('banks.index'), '', 'banks'], // A617
    ];
    $tiles = array_values(array_filter($tiles, fn ($t) => in_array($t[5], ['ratings', 'banks'], true) ? $d['banks'] > 0 : app(\App\Support\SectionFill::class)->has($t[5]))); // A606 · пустые разделы не показываем
@endphp
<section class="space-y-4" data-reveal>
    @if ($w['title'])@include('widgets._head', ['title' => $w['title'], 'icon' => 'layers'])@endif
    <div class="prod-tiles {{ $narrow ? 'is-narrow' : '' }}">
        @foreach ($tiles as $i => [$icon, $name, $text, $href, $cls, $key])
            <a @if ($href) href="{{ $href }}" @endif class="card lift prod-tile {{ $cls }} is-{{ $key }}" data-reveal style="--d: {{ 0.04 * $i }}s">
                <span class="prod-top">
                    <span class="icon-tile {{ $i === 0 ? '!bg-white/60' : '' }}">@include('partials.icon', ['i' => $icon])</span>
                    {{-- главная цифра плитки --}}
                    @if ($key === 'deposits' && $rates)
                        <span class="prod-num">{{ rate_format(max($rates)) }}</span>
                    @elseif ($key === 'packages' && $cheap)
                        @php $fee = $cheap->monthly_fee ?? $cheap->annual_fee; @endphp
                        <span class="prod-num">{{ number_format((float) $fee, 0, ',', "\u{202F}") }}&nbsp;{{ currency_symbol($cheap->bank->country?->currency) }}<small>{{ $cheap->monthly_fee !== null ? '/мес' : '/год' }}</small></span>
                    @elseif ($key === 'ratings' && ($d['leader'] ?? null))
                        <span class="prod-num">{{ score_format($d['leader']->score(\App\Enums\RatingKind::Objective)) }}<small> из 5</small></span>
                    @elseif ($key === 'loans' && ($d['loanRate'] ?? null))
                        <span class="prod-num"><small>от</small> {{ rate_format($d['loanRate']) }}</span>
                    @endif
                </span>

                @if ($key === 'cards' && $topCards->isNotEmpty() && ! $narrow)
                    {{-- A531 · стопка лучших по кэшбэку: при наведении расходится веером --}}
                    <span class="prod-stack" aria-hidden="true" style="--n: {{ $topCards->count() }}">
                        @foreach ($topCards->reverse()->values() as $k => $c)
                            <span class="prod-stack-card" style="--k: {{ $topCards->count() - 1 - $k }}">@include('partials.plastic', ['card' => $c])</span>
                        @endforeach
                    </span>
                @elseif ($key === 'deposits' && count($rates) > 1)
                    {{-- A532 · столбики лучших ставок по банкам: высота — доля от лучшей --}}
                    <span class="prod-bars" aria-hidden="true">
                        @php $hi = max($rates); $lo = min($rates) - (max($rates) - min($rates)) * 0.4; @endphp
                        @foreach ($rates as $k => $r)<i style="--h: {{ round(($r - $lo) / max(0.01, $hi - $lo) * 100) }}%; --k: {{ $k }}"></i>@endforeach
                    </span>
                @elseif ($key === 'systems' && $sysList->isNotEmpty())
                    <span class="prod-marks" aria-hidden="true">
                        @foreach ($sysList as $k => $ps)<span style="--k: {{ $k }}">@include('partials.ps-mark', ['ps' => $ps, 'c' => 'h-4', 's' => null, 'altMark' => false])</span>@endforeach
                    </span>
                @endif

                <span class="prod-foot">
                    <span class="prod-name">{{ $name }}</span>
                    <span class="block text-sm muted mt-1">
                        @if ($key === 'cards' && $topCards->isNotEmpty())
                            {{ $text }} · кэшбэк до {{ percent_format($topCards->first()->cashback_max) }} в {{ $topCards->first()->name }}
                        @elseif ($key === 'packages' && $cheap)
                            {{ $text }} · {{ $cheap->name }}, {{ $cheap->bank->displayName() }}
                        @elseif ($key === 'ratings' && ($d['leader'] ?? null))
                            Первый по открытым данным: {{ $d['leader']->bank->displayName() }}
                        @else
                            {{ $text }}
                        @endif
                    </span>
                </span>
                @if ($href)<span class="prod-go" aria-hidden="true">@include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</span>@endif
            </a>
        @endforeach
    </div>
</section>
