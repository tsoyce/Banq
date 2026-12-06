{{-- A320 · Тарифы таблицей: карты, пакеты, ставки вкладов, кредиты. Колонки — App\Support\Tariffs\TariffSheets,
     клиент — resources/js/sheet.js (тот же, что у общей таблицы), запись — движок обмена. A321 — история строки справа. --}}
@extends('layouts.admin', ['title' => 'Тарифы · '.$sheet['label'], 'crumbTail' => $sheet['label'], 'wide' => true])

@php($mod = str_contains(request()->userAgent() ?? '', 'Mac') ? '⌘' : 'Ctrl')
@section('content')
<div x-data="sheet(@js($config))" class="tariffs" @keydown.escape.window="help = false; colsOpen = false">
    <header class="tariffs-head">
        <h1 class="font-display font-bold text-3xl">Тарифы</h1>
        <nav class="seg" aria-label="Таблицы тарифов">
            @foreach ($sheets as $k => $s)
                <a href="{{ route('admin.tariffs.show', $k) }}" class="{{ $k === $kind ? 'is-active' : '' }}" @if ($k === $kind) aria-current="page" @endif>
                    @include('partials.icon', ['i' => $s['icon'], 'c' => 'w-4 h-4']) {{ $s['label'] }} <span class="seg-count">{{ $counts[$k] }}</span>
                </a>
            @endforeach
        </nav>
        <div class="tariffs-save">
            <button type="button" class="btn btn-ghost !py-2 text-sm" @click="save(true)" :disabled="busy || !dirty" :class="(busy || !dirty) && 'opacity-50'" title="Проверить без записи · {{ $mod }}+Shift+S">@include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4']) Проверить</button>
            <button type="button" class="btn btn-primary !py-2 text-sm min-w-36 justify-center" @click="save(false)" :disabled="busy || !dirty" :class="(busy || !dirty) && 'opacity-50'" title="{{ $mod }}+S">
                <span x-text="busy ? 'Сохраняю…' : (dirty ? 'Сохранить · ' + dirty : 'Сохранено')"></span>
            </button>
        </div>
    </header>

    <div class="tariffs-bar admin-glass">
        <select x-model="bank" @change="load()" class="input !py-2 !w-auto text-sm max-w-48" aria-label="Банк">
            <option value="">Все банки</option>
            <template x-for="b in banks" :key="b.code"><option :value="b.code" x-text="b.name"></option></template>
        </select>
        <label class="relative">
            <span class="sr-only">Поиск</span>
            @include('partials.icon', ['i' => 'search', 'c' => 'w-4 h-4 faint absolute left-3 top-1/2 -translate-y-1/2'])
            <input x-ref="search" x-model="q" @input.debounce.150ms="grid.setFilter(q)" @keydown.escape="q = ''; grid.setFilter(''); grid.scroll.focus()" @keydown.enter="grid.scroll.focus()"
                   class="input !py-2 !pl-9 !w-48 text-sm" placeholder="Найти ({{ $mod }}+F)">
        </label>
        @if ($config['hasRates'])
            <label class="switch text-sm"><span>Только действующие</span><input type="checkbox" class="sr-only" x-model="current" @change="load()"><i></i></label>
        @endif
        <span class="tariffs-sep"></span>
        @unless ($config['fixedRows'])
            <button type="button" class="btn btn-ghost !p-2.5" @click="grid.insertRows(true); grid.scroll.focus()" title="Новая ставка · {{ $mod }}+Enter" aria-label="Новая ставка">@include('partials.icon', ['i' => 'plus', 'c' => 'w-4 h-4'])</button>
            <button type="button" class="btn btn-ghost !p-2.5" @click="grid.deleteRows(); grid.scroll.focus()" title="Закрыть ставку · {{ $mod }}+−" aria-label="Закрыть ставку">@include('partials.icon', ['i' => 'trash', 'c' => 'w-4 h-4'])</button>
        @endunless
        <button type="button" class="btn btn-ghost !p-2.5" @click="grid.undo(); grid.scroll.focus()" :disabled="!canUndo" :class="!canUndo && 'opacity-40'" title="Отменить · {{ $mod }}+Z" aria-label="Отменить">@include('partials.icon', ['i' => 'undo', 'c' => 'w-4 h-4'])</button>
        <button type="button" class="btn btn-ghost !p-2.5" @click="grid.redo(); grid.scroll.focus()" :disabled="!canRedo" :class="!canRedo && 'opacity-40'" title="Вернуть · {{ $mod }}+Y" aria-label="Вернуть">@include('partials.icon', ['i' => 'redo', 'c' => 'w-4 h-4'])</button>
        <div class="relative" @click.outside="colsOpen = false">
            <button type="button" class="btn btn-ghost !py-2 text-sm" @click="colsOpen = !colsOpen" :aria-expanded="colsOpen">@include('partials.icon', ['i' => 'layers', 'c' => 'w-4 h-4']) Колонки</button>
            <div x-show="colsOpen" x-cloak x-transition.opacity class="card absolute z-20 mt-2 p-2 w-64 max-h-80 overflow-y-auto shadow-2xl">
                <template x-for="c in columns" :key="c.key">
                    <label class="flex items-center gap-2 px-2 py-1.5 rounded-lg hover:bg-[var(--card-2)] text-sm cursor-pointer">
                        <input type="checkbox" :checked="!hiddenKeys.includes(c.key)" @change="toggleCol(c.key)">
                        <span x-text="c.label"></span><span class="faint text-xs truncate ml-auto" x-text="c.group"></span>
                    </label>
                </template>
            </div>
        </div>
        <button type="button" class="btn btn-ghost !py-2 text-sm hidden md:inline-flex" @click="help = !help" :aria-expanded="help">@include('partials.icon', ['i' => 'info', 'c' => 'w-4 h-4']) Клавиши</button>
        <div class="ml-auto flex items-center gap-2">
            <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                <button type="button" class="btn btn-ghost !py-2 text-sm" @click="open = !open">@include('partials.icon', ['i' => 'download', 'c' => 'w-4 h-4']) Файл</button>
                <div x-show="open" x-cloak x-transition.opacity class="card absolute right-0 z-20 mt-2 p-2 w-48 shadow-2xl grid">
                    @foreach (\App\Services\Exchange\DataExchange::FORMAT_LABELS as $f => $l)
                        <a :href="exportHref('{{ $f }}')" class="px-3 py-1.5 rounded-lg hover:bg-[var(--card-2)] text-sm">Скачать {{ $l }}</a>
                    @endforeach
                </div>
            </div>
            <button type="button" class="btn !py-2 text-sm" :class="histOpen ? 'btn-primary' : 'btn-ghost'" @click="toggleHistory()" :aria-pressed="histOpen" title="История строки">@include('partials.icon', ['i' => 'history', 'c' => 'w-4 h-4']) История</button>
        </div>
    </div>

    <div x-show="help" x-cloak x-transition.opacity class="card p-5 grid sm:grid-cols-2 xl:grid-cols-4 gap-x-6 gap-y-2 text-sm">
        @foreach ([
            ['← ↑ → ↓', 'перемещение'], ['Shift + стрелки', 'выделить'], ['Enter · F2', 'править'], ['Любая цифра', 'заменить'],
            ['Enter / Tab', 'записать и дальше'], ['Esc', 'отменить правку'], ['Delete', 'очистить'], [$mod.' + C / V', 'копировать / вставить'],
            [$mod.' + D', 'заполнить вниз'], [$mod.' + Z / Y', 'отменить / вернуть'], [$mod.' + S', 'сохранить'], [$mod.' + Shift + S', 'проверить'],
        ] as [$k, $l])
            <p class="flex items-center justify-between gap-3"><kbd class="k">{{ $k }}</kbd><span class="muted text-right">{{ $l }}</span></p>
        @endforeach
        <p class="faint text-xs sm:col-span-2 xl:col-span-4 pt-2">Из Excel: диапазон с заголовками «Банк», «{{ $sheet['groups'][0]['cols'][array_keys($sheet['groups'][0]['cols'])[1]][0] }}» и нужными колонками — строки найдутся по банку и названию.</p>
    </div>

    <div class="tariffs-body" :class="histOpen && 'has-aside'">
        <div class="sheet sheet--tariffs">
            <div x-ref="grid" :class="loading && 'opacity-0'"></div>
            <div x-show="loading" class="sheet-skeleton" aria-hidden="true">
                @for ($i = 0; $i < 9; $i++)<span class="skeleton" style="--w: {{ [92, 76, 84, 64, 88, 72, 80, 68, 90][$i] }}%"></span>@endfor
            </div>
        </div>

        <aside x-show="histOpen" x-cloak x-transition.opacity class="tariffs-aside admin-glass" aria-label="История строки">
            <template x-if="!cur?.id"><p class="muted text-sm">Встаньте на строку — здесь будут её правки.</p></template>
            <template x-if="cur?.id">
                <div class="grid gap-4">
                    <div>
                        <p class="label" x-text="cur.bank"></p>
                        <p class="font-semibold leading-tight" x-text="cur.name"></p>
                    </div>
                    <template x-if="hist?.chain?.length">
                        <div class="grid gap-1">
                            <p class="label">Ставка по датам</p>
                            <template x-for="r in hist.chain" :key="r.from + r.rate">
                                <div class="hist-rate" :class="r.current && 'is-current'">
                                    <span class="mono" x-text="fmt(r.rate) + '%'"></span>
                                    <span class="faint text-xs" x-text="date(r.from) + (r.to ? ' — ' + date(r.to) : ' — сейчас')"></span>
                                </div>
                            </template>
                        </div>
                    </template>
                    <div class="grid gap-1">
                        <p class="label">Правки</p>
                        <template x-if="histBusy && !hist"><span class="skeleton h-12 rounded-xl"></span></template>
                        <template x-if="hist && !hist.changes.length"><p class="faint text-sm">Правок пока не было.</p></template>
                        <template x-for="(c, i) in hist?.changes ?? []" :key="i">
                            <div class="hist-item" :class="c.field === cur.field && 'is-field'">
                                <p class="text-sm"><b x-text="c.label"></b> <span class="faint" x-text="fmt(c.old)"></span> <span class="faint">→</span> <span x-text="fmt(c.new)"></span></p>
                                <p class="faint text-xs" :title="c.at" x-text="[c.ago, c.who, c.source, c.file].filter(Boolean).join(' · ')"></p>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </aside>
    </div>

    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-[13px]">
        <span class="mono muted" x-text="info"></span>
        <span class="sheet-legend muted"><i style="background: color-mix(in oklab, var(--brand-2) 45%, transparent)"></i><span x-text="counts.changed"></span> изменено</span>
        @unless ($config['fixedRows'])<span class="sheet-legend muted"><i style="background: var(--ok)"></i><span x-text="counts.added"></span> новых</span>@endunless
        <span class="sheet-legend" x-show="counts.errors" x-cloak style="color: var(--bad)"><i style="background: var(--bad)"></i><span x-text="counts.errors"></span> с ошибкой</span>
        <span class="sheet-legend muted"><i class="is-mark"></i>менялось за {{ \App\Http\Controllers\Admin\TariffController::RECENT_DAYS }} дней</span>
        <span class="faint ml-auto"><span x-text="counts.total"></span> строк</span>
    </div>
</div>
@endsection
