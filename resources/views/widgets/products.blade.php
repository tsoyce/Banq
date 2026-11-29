{{-- A62 · Разделы продуктов большими плитками: вклады, карты, пакеты услуг, платёжные системы, кредиты (A84 — живая плитка). --}}
@php
    $tiles = [
        ['card', 'Карты', $d['cards'] ? $d['cards'].' '.plural($d['cards'], 'карта', 'карты', 'карт').($d['cashback'] ? ' · кэшбэк до '.percent_format($d['cashback']) : '') : 'Дебетовые и кредитные', route('cards.index'), 'is-big card-soft'],
        ['piggy', 'Вклады', $d['deposits'] ? $d['deposits'].' '.plural($d['deposits'], 'вклад', 'вклада', 'вкладов').' в '.$d['banks'].' '.plural($d['banks'], 'банке', 'банках', 'банках') : 'Ставки и доход', route('deposits.index'), ''],
        ['gift', 'Пакеты услуг', $d['packages'] ? $d['packages'].' '.plural($d['packages'], 'пакет', 'пакета', 'пакетов') : 'Тарифы обслуживания', route('packages.index'), ''],
        ['globe', 'Платёжные системы', $d['systems'].' '.plural($d['systems'], 'система', 'системы', 'систем').' и уровни карт', route('payment-systems.index'), ''],
        ['loan', 'Кредиты', ($d['loans'] ?? 0) ? $d['loans'].' '.plural($d['loans'], 'программа', 'программы', 'программ').(($d['loanRate'] ?? null) ? ' · ставка от '.rate_format($d['loanRate']) : '') : 'Ставки, платёж и переплата', route('loans.index'), ''], // A84
    ];
@endphp
<section class="space-y-4" data-reveal>
    @if ($w['title'])@include('widgets._head', ['title' => $w['title'], 'icon' => 'layers'])@endif
    <div class="prod-tiles {{ $narrow ? 'is-narrow' : '' }}">
        @foreach ($tiles as $i => [$icon, $name, $text, $href, $cls])
            <a @if ($href) href="{{ $href }}" @endif class="card lift prod-tile {{ $cls }}" data-reveal style="--d: {{ 0.04 * $i }}s">
                <span class="icon-tile {{ $i === 0 ? '!bg-white/60' : '' }}">@include('partials.icon', ['i' => $icon])</span>
                <span><span class="prod-name">{{ $name }}</span><span class="block text-sm muted mt-1">{{ $text }}</span></span>
                @if ($href)<span class="prod-go" aria-hidden="true">@include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</span>@endif
            </a>
        @endforeach
    </div>
</section>
