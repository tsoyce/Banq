{{-- A63 · Админка → Виджеты: зоны (вкладки), список виджетов зоны — перетаскивание или ↑↓, вкл/выкл, заголовок, страна, настройки;
     справа — каталог видов для добавления. Сохраняется вся зона разом (WidgetController::save). --}}
@extends('layouts.admin', ['title' => 'Виджеты'])

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="font-display font-bold text-3xl">Виджеты</h1>
        <p class="muted mt-1 max-w-2xl">Из чего собраны меню и главная: порядок, состав и настройки блоков. Перетаскивайте строки, включайте и выключайте, добавляйте новые из каталога справа.</p>
    </div>
    <a href="{{ url('/') }}" target="_blank" class="btn btn-ghost">@include('partials.icon', ['i' => 'external', 'c' => 'w-4 h-4']) Открыть сайт</a>
</div>

<nav class="cmp-tabs mt-6" aria-label="Зоны">
    @foreach ($areas as $key => [$label])
        <a href="{{ route('admin.widgets.index', ['area' => $key]) }}" class="{{ $key === $area ? 'is-active' : '' }}">{{ $label }}@if ($counts[$key] ?? 0)<span class="cmp-count">{{ $counts[$key] }}</span>@endif</a>
    @endforeach
</nav>

@if ($errors->any())<div class="card p-4 mt-4 text-sm" style="background: color-mix(in oklab, var(--bad) 10%, var(--card))">{{ $errors->first() }}</div>@endif

<div class="grid xl:grid-cols-[minmax(0,1fr)_360px] gap-4 mt-4" x-data="widgetEditor(@js($rows), @js($types))">
    <form method="POST" action="{{ route('admin.widgets.save', $area) }}" class="glass p-5 space-y-4" @submit="$refs.rows.value = JSON.stringify(rows)">
        @csrf @method('PUT')
        <input type="hidden" name="rows" x-ref="rows">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="font-display font-bold text-xl">{{ $areas[$area][0] }}</h2>
                <p class="text-sm muted mt-0.5">{{ $areas[$area][1] }}</p>
            </div>
            @if ($isDefault)<span class="chip">набор по умолчанию</span>@endif
        </div>

        <ol class="space-y-2" @dragover.prevent>
            <template x-for="(r, i) in rows" :key="r._k">
                <li class="wg-row plate" :class="{ 'is-off': !r.is_active, 'is-drag': drag === i, 'is-heading': r.type === 'heading' }"
                    draggable="true" @dragstart="start(i, $event)" @dragenter.prevent="over(i)" @dragend="drag = null">
                    <div class="wg-line">
                        <span class="wg-grip" title="Перетащить" aria-hidden="true">⋮⋮</span>
                        <span class="icon-tile !w-9 !h-9 !rounded-[10px]" :title="types[r.type]?.label" x-html="icon(r.type)"></span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-[11px] font-semibold uppercase tracking-wider muted" x-text="types[r.type]?.label || r.type"></span>
                            <input class="wg-title" x-model="r.title" :placeholder="placeholder(r)" maxlength="160" aria-label="Заголовок" @mousedown.stop draggable="false">
                        </span>
                        <span class="chip !py-0.5" x-show="r.country_id" x-text="countryName(r.country_id)"></span>
                        <label class="switch !p-0" title="Показывать"><input type="checkbox" class="sr-only" x-model="r.is_active"><i></i></label>
                        <span class="flex items-center">
                            <button type="button" class="btn btn-ghost !p-2" @click="move(i, -1)" :disabled="i === 0" aria-label="Выше">↑</button>
                            <button type="button" class="btn btn-ghost !p-2" @click="move(i, 1)" :disabled="i === rows.length - 1" aria-label="Ниже">↓</button>
                            <button type="button" class="btn btn-ghost !p-2" @click="r._open = !r._open" :aria-expanded="!!r._open" aria-label="Настройки">@include('partials.icon', ['i' => 'settings', 'c' => 'w-4 h-4'])</button>
                            <button type="button" class="btn btn-ghost !p-2 hover:!text-[var(--bad)]" @click="rows.splice(i, 1)" aria-label="Убрать">@include('partials.icon', ['i' => 'trash', 'c' => 'w-4 h-4'])</button>
                        </span>
                    </div>
                    <div class="wg-panel" x-show="r._open" x-transition.opacity x-cloak>
                        <p class="text-xs muted sm:col-span-2" x-text="types[r.type]?.hint"></p>
                        <template x-for="f in (types[r.type]?.fields || [])" :key="f.name">
                            <label class="field" :class="f.type === 'textarea' && 'sm:col-span-2'">
                                <span x-text="f.label"></span>
                                <template x-if="f.type === 'select'">
                                    <select class="input !py-2 text-sm" x-model="r.settings[f.name]">
                                        <template x-for="(label, val) in f.options" :key="val"><option :value="val" x-text="label" :selected="String(r.settings[f.name] ?? '') === String(val)"></option></template>
                                    </select>
                                </template>
                                <template x-if="f.type === 'number'"><input type="number" class="input !py-2 text-sm" :min="f.min" :max="f.max" x-model.number="r.settings[f.name]"></template>
                                <template x-if="f.type === 'bool'"><span class="switch !justify-start"><input type="checkbox" class="sr-only" x-model="r.settings[f.name]"><i></i></span></template>
                                <template x-if="f.type === 'textarea'"><textarea class="input text-sm" rows="4" x-model="r.settings[f.name]"></textarea></template>
                                <template x-if="f.type === 'text' || f.type === 'url'"><input :type="f.type === 'url' ? 'text' : 'text'" class="input !py-2 text-sm" x-model="r.settings[f.name]" :placeholder="f.type === 'url' ? '/ или https://' : ''"></template>
                                <span class="text-xs faint !font-normal" x-show="f.help" x-text="f.help"></span>
                            </label>
                        </template>
                        <label class="field">
                            <span>Страна</span>
                            <select class="input !py-2 text-sm" x-model="r.country_id">
                                <option value="">Все страны</option>
                                @foreach ($countries as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                            </select>
                        </label>
                    </div>
                </li>
            </template>
        </ol>
        <p class="empty" x-show="!rows.length">Зона пуста — добавьте виджет из каталога справа.</p>

        <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-[var(--line)]">
            <button class="btn btn-primary">@include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4']) Сохранить зону</button>
            <span class="text-sm muted" x-show="dirty" x-cloak>есть несохранённые изменения</span>
        </div>
    </form>

    <aside class="space-y-4">
        <section class="glass p-5">
            <h2 class="font-display font-bold text-lg mb-3">Добавить</h2>
            <div class="grid gap-2">
                <template x-for="t in Object.values(types)" :key="t.key">
                    <button type="button" class="wg-type" @click="add(t.key)">
                        <span class="icon-tile !w-9 !h-9 !rounded-[10px]" x-html="icon(t.key)"></span>
                        <span class="min-w-0 text-left"><b class="block text-sm" x-text="t.label"></b><span class="block text-xs muted" x-text="t.hint"></span></span>
                        @include('partials.icon', ['i' => 'plus', 'c' => 'w-4 h-4 muted ml-auto shrink-0'])
                    </button>
                </template>
            </div>
        </section>
        @unless ($isDefault)
            <form method="POST" action="{{ route('admin.widgets.reset', $area) }}" class="glass p-5 space-y-2" onsubmit="return confirm('Вернуть зону к набору по умолчанию? Ваши виджеты этой зоны удалятся.')">
                @csrf @method('DELETE')
                <p class="text-sm muted">Вернуть зону к стандартному набору и порядку.</p>
                <button class="btn btn-ghost w-full">Сбросить к стандартному</button>
            </form>
        @endunless
    </aside>
</div>

{{-- Иконки видов: SVG из partials/icon, чтобы рисовать их в Alpine-шаблоне --}}
<template id="wg-icons">
    @foreach ($types as $k => $t)<span data-k="{{ $k }}">@include('partials.icon', ['i' => $t['icon'], 'c' => 'w-[18px] h-[18px]'])</span>@endforeach
</template>
@endsection
