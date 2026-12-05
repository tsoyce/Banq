{{-- A283 · Таблица баллов авторского рейтинга: строка — предмет, колонки — критерии; итог и место — сразу; ↑↓ ходят по колонке. --}}
@extends('layouts.admin', ['title' => 'Оценки · '.$rating->title, 'crumbTail' => $rating->title])
@php $meta = $rating->subjectMeta(); @endphp

@section('content')
<div x-data="ratingGrid(@js($rows), @js($criteria), {{ $rating->scale }}, @js(route('admin.blog.lookup')), @js($rating->subject))" class="space-y-6">
<header class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="font-display font-bold text-3xl">{{ $rating->title }}</h1>
        <p class="muted text-sm mt-1">{{ $meta['label'] }} · {{ $rating->country ? $rating->country->flag.' '.$rating->country->name : 'все страны' }} · шкала 0–{{ $rating->scale }} · {{ \App\Models\AuthorRating::STATUSES[$rating->status] }}</p>
        <nav class="seg mt-3" aria-label="Разделы рейтинга">
            <a href="{{ route('admin.author-ratings.scores', $rating) }}" class="is-active">Оценки</a>
            <a href="{{ route('admin.author-ratings.edit', $rating) }}" class="muted">Настройки</a>
        </nav>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('ratings.author.show', $rating) }}" target="_blank" class="btn btn-ghost">На сайте @include('partials.icon', ['i' => 'external', 'c' => 'w-4 h-4'])</a>
        <button form="scores-form" class="btn btn-primary">Сохранить<span x-show="dirty" x-cloak>&nbsp;•</span></button>
    </div>
</header>

@if (! $criteria)
    <p class="card p-6 muted">Сначала задайте критерии в <a href="{{ route('admin.author-ratings.edit', $rating) }}" class="underline">настройках</a>.</p>
@else
<form id="scores-form" method="POST" action="{{ route('admin.author-ratings.scores.save', $rating) }}" @input="dirty = true" @submit="dirty = false">
    @csrf @method('PUT')
    <div class="card p-3 sm:p-4 overflow-x-auto">
        <table class="table tabular score-grid">
            <thead><tr>
                <th class="w-10"><button type="button" @click="sortByTotal()" title="Упорядочить по итогу">#</button></th>
                <th class="min-w-[14rem]">{{ $meta['one'] }}</th>
                @foreach ($criteria as $cr)
                    <th class="!text-center min-w-[5.5rem]" title="{{ $cr['hint'] }}">{{ $cr['label'] }}<span class="block text-[0.68rem] font-normal muted">вес {{ $cr['weight'] }}</span></th>
                @endforeach
                <th class="!text-right">Итог</th>
                <th class="w-20"></th>
            </tr></thead>
            <tbody>
                <template x-for="(r, i) in rows" :key="r.key">
                    <tr :class="r.openNote && 'is-open'">
                        <td class="muted text-sm" x-text="place(r)"></td>
                        <td>
                            <input type="hidden" :name="`rows[${i}][key]`" :value="r.key">
                            <span class="font-semibold block truncate max-w-[18rem]" x-text="r.title"></span>
                            <span class="text-xs muted block"><span x-text="r.sub"></span><span x-show="r.hidden" class="text-[var(--bad)]"> · скрыт на сайте</span><span x-show="r.updated" x-text="(r.sub ? ' · ' : '') + 'оценено ' + r.updated"></span></span>
                            <div x-show="r.openNote" x-cloak class="grid gap-2 mt-3 min-w-[16rem]">
                                <textarea class="input !py-2 text-sm" rows="2" maxlength="2000" :name="`rows[${i}][verdict]`" x-model="r.verdict" placeholder="Вывод: кому и почему"></textarea>
                                <textarea class="input !py-2 text-sm" rows="2" maxlength="2000" :name="`rows[${i}][pros]`" x-model="r.pros" placeholder="Плюсы — по строке"></textarea>
                                <textarea class="input !py-2 text-sm" rows="2" maxlength="2000" :name="`rows[${i}][cons]`" x-model="r.cons" placeholder="Минусы — по строке"></textarea>
                            </div>
                            <template x-if="!r.openNote">
                                <span><input type="hidden" :name="`rows[${i}][verdict]`" :value="r.verdict"><input type="hidden" :name="`rows[${i}][pros]`" :value="r.pros"><input type="hidden" :name="`rows[${i}][cons]`" :value="r.cons"></span>
                            </template>
                        </td>
                        @foreach ($criteria as $j => $cr)
                            <td class="!text-center align-top"><input type="number" step="0.5" min="0" max="{{ $rating->scale }}" inputmode="decimal" class="input score-cell"
                                :name="`rows[${i}][scores][{{ $cr['key'] }}]`" x-model="r.scores['{{ $cr['key'] }}']" :data-cell="`${i}-{{ $j }}`"
                                @keydown.arrow-up="nav($event, i, {{ $j }})" @keydown.arrow-down="nav($event, i, {{ $j }})" aria-label="{{ $cr['label'] }}"></td>
                        @endforeach
                        <td class="!text-right align-top"><b class="text-lg" x-text="fmt(total(r))"></b><span class="block text-[0.68rem] muted" x-text="filled(r) + ' из {{ count($criteria) }}'"></span></td>
                        <td class="!text-right align-top whitespace-nowrap">
                            <button type="button" class="btn btn-ghost !p-2" @click="r.openNote = !r.openNote" :class="(r.verdict || r.pros || r.cons) && 'text-[var(--brand-1)]'" title="Вывод, плюсы и минусы">@include('partials.icon', ['i' => 'pen', 'c' => 'w-4 h-4'])</button>
                            <button type="button" class="btn btn-ghost !p-2" @click="remove(i)" title="Убрать из рейтинга">@include('partials.icon', ['i' => 'x', 'c' => 'w-4 h-4'])</button>
                        </td>
                    </tr>
                </template>
                <tr x-show="!rows.length"><td colspan="{{ count($criteria) + 4 }}" class="text-center muted py-8">Добавьте {{ mb_strtolower($meta['acc'] ?? $meta['one']) }} — поиск ниже.</td></tr>
            </tbody>
        </table>

        <div class="relative mt-3 max-w-md" @click.outside="open = false">
            <input x-model="q" @input.debounce.250ms="search()" @focus="found.length && (open = true)" @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                   @keydown.enter.prevent="add(found[active])" class="input !py-2.5" placeholder="+ {{ $meta['one'] }}: начните вводить название" aria-label="Добавить в рейтинг">
            <div class="ed-menu w-full max-h-72 overflow-y-auto" x-show="open && found.length" x-cloak>
                <template x-for="(it, n) in found" :key="it.key">
                    <button type="button" @click="add(it)" :disabled="has(it.key)" :class="[has(it.key) && 'opacity-40', n === active && 'is-active']">
                        <span class="min-w-0"><b class="block truncate" x-text="it.title"></b><span class="hint truncate" x-text="it.sub"></span></span>
                    </button>
                </template>
            </div>
        </div>
    </div>
    @if ($errors->any())<ul class="error mt-4">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <p class="text-xs muted mt-3">Баллы 0–{{ $rating->scale }}, шаг 0,5. Убранная строка удаляется при сохранении. На сайте — только предметы с итогом.</p>
</form>
@endif
</div>
@endsection
