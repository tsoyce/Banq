{{-- A333 · новая вёрстка под оболочку A332: полоса сводки, стеклянные фильтры, плавающие массовые действия, строка открывает запись. A70 · группа раздела — в хлебных крошках макета. A24 · Список ресурса: сводка, поиск, фильтры, сортировка по колонкам, выбор строк и массовые действия, экспорт. --}}
@extends('layouts.admin', ['title' => $resource->label()])

@php
    $filters = $resource->filters();
    $actions = $resource->bulkActions();
    [$sortCol, $sortDir] = $sort;
    $base = request()->except(['page']);
@endphp

@section('content')
<header class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="font-display font-bold text-3xl flex items-center gap-3">{{ $resource->label() }} <span class="faint text-xl tabular">{{ $items->total() }}</span></h1>
        @if ($resource->description())<p class="muted text-sm mt-1 max-w-2xl">{{ $resource->description() }}</p>@endif
    </div>
    <div class="flex flex-wrap gap-2">
        @if ($resource->exchangeEntity()){{-- A368 · два вида одних данных: список с карточками и таблица «как Excel» --}}
            <span class="chip whitespace-nowrap self-center" aria-current="page" style="background: var(--ink); color: var(--ink-text)">Список</span>
            <a href="{{ route('admin.exchange.grid', $resource->exchangeEntity()) }}" class="chip whitespace-nowrap self-center" title="Те же записи таблицей: правка, вставка из Excel">Таблица</a>
        @endif
        @foreach ($resource->headerActions() as $ha){{-- A106 --}}
            @if ($ha['post'] ?? false)
                <form method="POST" action="{{ $ha['url'] }}">@csrf<button class="btn {{ ($ha['primary'] ?? false) ? 'btn-primary' : 'btn-ghost' }} !py-2.5 text-sm">@include('partials.icon', ['i' => $ha['icon'] ?? 'refill', 'c' => 'w-4 h-4']) {{ $ha['label'] }}</button></form>
            @else
                <a href="{{ $ha['url'] }}" class="btn {{ ($ha['primary'] ?? false) ? 'btn-primary' : 'btn-ghost' }} !py-2.5 text-sm">@include('partials.icon', ['i' => $ha['icon'] ?? 'arrow', 'c' => 'w-4 h-4']) {{ $ha['label'] }}</a>
            @endif
        @endforeach
        @if ($resource->exchangeEntity())
            {{-- A46 · «Экспорт» с выбором формата (не привязан к XLSX) и «Импорт» — в общий обмен данными; страна — из плашки --}}
            <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                <button type="button" class="btn btn-ghost !py-2.5 text-sm" @click="open = !open" :aria-expanded="open" aria-haspopup="menu">@include('partials.icon', ['i' => 'download', 'c' => 'w-4 h-4']) Экспорт</button>
                <div x-show="open" x-cloak x-transition.origin.top.right class="absolute right-0 top-full mt-2 z-30 card p-1.5 min-w-52 shadow-xl" role="menu">
                    <p class="label px-3 pt-1.5 pb-1">Всё в формате</p>
                    @foreach (\App\Services\Exchange\DataExchange::FORMAT_LABELS as $fk => $fl)
                        <a role="menuitem" href="{{ route('admin.exchange.export', array_filter(['entities' => [$resource->exchangeEntity()], 'format' => $fk, 'country' => app(\App\Support\AdminScope::class)->code()])) }}" class="flex items-center justify-between gap-3 px-3 py-2 rounded-xl text-sm font-semibold hover:bg-[var(--card-2)]">{{ $fl }} <span class="faint mono text-xs">.{{ $fk === 'yaml' ? 'yaml' : $fk }}</span></a>
                    @endforeach
                </div>
            </div>
            <a href="{{ route('admin.exchange.index') }}" class="btn btn-ghost !py-2.5 text-sm">@include('partials.icon', ['i' => 'upload', 'c' => 'w-4 h-4']) Импорт</a>
        @endif
        @if ($resource->canCreate())
            <a href="{{ route('admin.resource.create', $resource->key()) }}" class="btn btn-primary !py-2.5">@include('partials.icon', ['i' => 'plus', 'c' => 'w-4 h-4']) Добавить {{ $resource->singular() }}</a>
        @endif
    </div>
</header>

@if ($runs = session('news_runs')){{-- A106 · итог «Собрать все сейчас» по источникам --}}
    <section class="card p-5 space-y-2">
        <h2 class="font-display font-bold text-lg">Сбор только что</h2>
        <ul class="divide-y divide-[var(--line)] text-sm">
            @foreach ($runs as $r)
                <li class="py-2 flex flex-wrap gap-x-3"><b>{{ $r['name'] }}</b>
                    @if ($r['error'])<span class="error">{{ $r['status'] === 'blocked' ? 'сайт запретил обход' : 'ошибка' }}: {{ $r['error'] }}</span>
                    @else<span class="muted">новых {{ $r['new'] }}@isset($r['published']) (на сайт {{ $r['published'] }}, на проверку {{ $r['review'] }})@endisset · не по теме {{ $r['off_topic'] ?? 0 }} · уже были {{ $r['seen'] }} · не прошли фильтр {{ $r['filtered'] }} · старые {{ $r['old'] }} · повторы {{ $r['duplicates'] }}</span>@endif
                </li>
            @endforeach
        </ul>
    </section>
@endif

@if ($summary = $resource->summary()){{-- A333 · сводка одной полосой вместо ряда больших плиток --}}
    <div class="stat-strip">
        @foreach ($summary as $label => $value)
            <div><span>{{ $label }}</span><b class="tabular">{{ number_format($value, 0, ',', ' ') }}</b></div>
        @endforeach
    </div>
@endif

{{-- Поиск и фильтры: GET-форма, состояние в URL. A333 · одна стеклянная полоса: выбор сразу применяет фильтр, «Найти» не нужна;
     заданный фильтр подсвечен; «по N» — внизу, у страниц (form="list-filters"). --}}
<form method="GET" id="list-filters" class="admin-glass list-bar" x-data="{ open: false }" :class="open && 'is-open'" @change="$el.requestSubmit()">
    <label class="list-search">
        <span class="sr-only">Поиск</span>
        @include('partials.icon', ['i' => 'search', 'c' => 'w-4 h-4'])
        <input name="q" value="{{ request('q') }}" placeholder="Поиск" @change.stop type="search">
    </label>
    @php($withOptions = collect($filters)->filter(fn ($f) => isset($f['options'])))
    @if ($withOptions->isNotEmpty()){{-- на телефоне фильтры прячутся за кнопкой --}}
        @php($on = $withOptions->keys()->filter(fn ($n) => request()->filled($n))->count())
        <button type="button" class="list-ftoggle {{ $on ? 'is-on' : '' }}" @click="open = !open" :aria-expanded="open">@include('partials.icon', ['i' => 'filter', 'c' => 'w-4 h-4']) Фильтры @if ($on)<span class="tabular">{{ $on }}</span>@endif</button>
    @endif
    @foreach ($filters as $name => $f)
        @if (isset($f['options']))
            <select name="{{ $name }}" class="pill-select {{ request()->filled($name) ? 'is-on' : '' }}" aria-label="{{ $f['label'] }}">
                <option value="">{{ $f['label'] }}</option>
                @foreach ($resource->options($f['options']) as $v => $l)<option value="{{ $v }}" @selected((string) request($name) === (string) $v)>{{ $l }}</option>@endforeach
            </select>
        @elseif (request()->filled($name))
            <input type="hidden" name="{{ $name }}" value="{{ request($name) }}">
            <span class="chip">{{ $f['label'] }}: {{ request($name) }}</span>
        @endif
    @endforeach
    @if (request('sort'))<input type="hidden" name="sort" value="{{ request('sort') }}"><input type="hidden" name="dir" value="{{ request('dir') }}">@endif
    <button class="sr-only" tabindex="-1">Найти</button>
    @if ($activeFilters)<a href="{{ route('admin.resource.index', $resource->key()) }}" class="list-reset">@include('partials.icon', ['i' => 'x', 'c' => 'w-3.5 h-3.5']) Сбросить {{ $activeFilters }}</a>@endif
</form>

<form method="POST" action="{{ route('admin.resource.bulk', $resource->key()) }}" class="list-card" x-data="bulkSelect({{ $items->total() }})" @submit="confirmRun($event)">
    @csrf
    @foreach (request()->only(['q', ...array_keys($filters)]) as $k => $v)<input type="hidden" name="filters[{{ $k }}]" value="{{ $v }}">@endforeach
    <template x-for="id in ids" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
    <input type="hidden" name="all" :value="all ? 1 : 0">

    <div class="overflow-x-auto">
        <table class="table list-table">
            <thead>
            <tr>
                <th class="w-10"><input type="checkbox" class="list-check" @change="toggleAll($event)" :checked="ids.length && ids.length === {{ $items->count() }}" aria-label="Выбрать все на странице"></th>
                @foreach ($resource->columns() as $col)
                    <th>
                        @if (! empty($col['sort']))
                            @php($isSorted = $sortCol === $col['sort'])
                            <a href="{{ request()->fullUrlWithQuery(['sort' => $col['sort'], 'dir' => $isSorted && $sortDir === 'asc' ? 'desc' : 'asc', 'page' => null]) }}" class="list-sort {{ $isSorted ? 'is-on' : '' }}">
                                {{ $col['label'] }} <span aria-hidden="true">{{ $isSorted ? ($sortDir === 'asc' ? '↑' : '↓') : '↕' }}</span>
                            </a>
                        @else
                            {{ $col['label'] }}
                        @endif
                    </th>
                @endforeach
                <th><span class="sr-only">Действия</span></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($items as $m)
                @php($editUrl = $resource->canEdit($m) ? route('admin.resource.edit', [$resource->key(), $m->getKey()]) : null)
                {{-- A333 · строка целиком открывает запись; флажок, ссылки и кнопки — сами по себе --}}
                <tr :class="ids.includes('{{ $m->getKey() }}') || all ? 'is-sel' : ''" @if ($editUrl) data-href="{{ $editUrl }}" @click="open($event)" @endif>
                    <td><input type="checkbox" data-row value="{{ $m->getKey() }}" x-model="ids" class="list-check" aria-label="Выбрать"></td>
                    @foreach ($resource->columns() as $col)
                        <td class="{{ $col['class'] ?? '' }}">
                            @if (isset($col['render']))
                                {{ $col['render']($m) }}
                            @else
                                {{ data_get($m, $col['key']) }}
                            @endif
                        </td>
                    @endforeach
                    <td class="list-acts">
                        @if ($url = $resource->publicUrl($m))<a href="{{ $url }}" target="_blank" class="list-act" title="На сайте" aria-label="На сайте">@include('partials.icon', ['i' => 'external', 'c' => 'w-4 h-4'])</a>@endif
                        @if ($editUrl)<a href="{{ $editUrl }}" class="list-act" title="Изменить" aria-label="Изменить">@include('partials.icon', ['i' => 'pen', 'c' => 'w-4 h-4'])</a>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ count($resource->columns()) + 2 }}" class="muted text-center py-12">
                    {{ $activeFilters ? 'Под фильтр ничего не попало.' : 'Пока пусто.' }}
                    @if ($resource->canCreate())<a href="{{ route('admin.resource.create', $resource->key()) }}" class="underline">Добавить</a> или <a href="{{ route('admin.exchange.index') }}" class="underline">загрузить данные</a>.@endif
                </td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    {{-- A333 · массовые действия — плавающая полоса, только когда что-то отмечено --}}
    @if ($actions || $resource->exchangeEntity())
        <div class="bulk-bar" x-show="count" x-cloak x-transition.opacity.duration.200ms>
            <p class="text-sm font-semibold">
                Выбрано <span class="tabular" x-text="count"></span>
                <button type="button" class="bulk-link" x-show="!all && ids.length && ids.length < total" @click="all = true">все {{ $items->total() }}</button>
            </p>
            <select name="action" class="pill-select" aria-label="Действие">
                @foreach ($actions as $k => $a)<option value="{{ $k }}" @if (! empty($a['confirm'])) data-confirm="{{ $a['confirm'] }}" @endif>{{ $a['label'] }}</option>@endforeach
                @if ($resource->exchangeEntity())<option value="export">Экспорт</option>@endif
            </select>
            @if ($resource->exchangeEntity())
                <select name="format" class="pill-select" aria-label="Формат экспорта">@foreach (\App\Services\Exchange\DataExchange::FORMAT_LABELS as $fk => $fl)<option value="{{ $fk }}">{{ $fl }}</option>@endforeach</select>
            @endif
            <button class="btn btn-primary !py-2 text-sm">Применить</button>
            <button type="button" class="bulk-x" @click="clear()" title="Снять выбор" aria-label="Снять выбор">@include('partials.icon', ['i' => 'x', 'c' => 'w-4 h-4'])</button>
        </div>
    @endif
</form>

<footer class="list-foot">
    <p class="faint text-sm tabular">@if ($items->total()){{ $items->firstItem() }}–{{ $items->lastItem() }} из {{ $items->total() }}@endif</p>
    <div class="flex items-center gap-3 flex-wrap">
        {{ $items->onEachSide(1)->links() }}
        <select name="per" form="list-filters" class="pill-select" aria-label="На странице" onchange="this.form.requestSubmit()">
            @foreach ([25, 50, 100, 200] as $n)<option value="{{ $n }}" @selected($perPage === $n)>по {{ $n }}</option>@endforeach
        </select>
    </div>
</footer>
@endsection
