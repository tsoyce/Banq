{{-- A272 · Окно поиска по сайту: открывается кнопкой в шапке, ⌘K / Ctrl+K и «/». На телефоне — во весь экран.
     Пока запрос пуст — недавние запросы и разделы; дальше — подсказки по группам и переход на страницу /search. --}}
@php($icons = collect(\App\Services\Search\SiteSearch::TYPES)->map(fn ($t) => view('partials.icon', ['i' => $t[1], 'c' => 'w-[18px] h-[18px]'])->render())->all())
@php($quick = collect(\App\Support\Navigation::side())->flatMap(fn ($g) => $g['items'])->reject(fn ($it) => in_array($it['key'], ['home', 'calc'], true))->take(8)->values())
<div x-data="sitePalette('{{ route('search.suggest') }}', '{{ route('search') }}', @js($icons))" @search-open.window="show($event.detail?.q ?? null)"
     @keydown.window.meta.k.prevent="open ? hide() : show()" @keydown.window.ctrl.k.prevent="open ? hide() : show()" @keydown.window.slash="hotkey($event)">
<template x-teleport="body">
    <div class="search-overlay" x-show="open" x-cloak x-transition.opacity.duration.200ms @keydown.escape.prevent.stop="hide()" @click.self="hide()">
        <div class="search-box" role="dialog" aria-modal="true" aria-label="Поиск по сайту" x-trap.noscroll="open">
            <form class="search-input-row" action="{{ route('search') }}" method="get" @submit.prevent="go($event)">
                @include('partials.icon', ['i' => 'search', 'c' => 'w-5 h-5 faint shrink-0'])
                <input x-ref="q" x-model="q" name="q" type="search" autocomplete="off" spellcheck="false" enterkeyhint="search"
                       @input.debounce.180ms="search()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
                       placeholder="Банк, карта, вклад, статья…" aria-label="Что найти" role="combobox" aria-autocomplete="list" :aria-expanded="!!res">
                <span class="search-spin" x-show="loading" x-cloak></span>
                <button type="button" class="sm:hidden text-sm font-semibold muted px-1" @click="hide()">Отмена</button>
                <kbd class="hidden sm:inline-flex" @click="hide()">Esc</kbd>
            </form>

            <div class="search-body">
                {{-- Пустой запрос: недавние и разделы --}}
                <template x-if="q.trim().length < 2">
                    <div>
                        <template x-if="recent.length">
                            <div class="search-group">
                                <div class="search-group-head"><span>Недавние</span><button type="button" class="normal-case tracking-normal text-[0.8rem] muted hover:text-[var(--text)]" @click="forget()">Очистить</button></div>
                                <div class="search-chips">
                                    <template x-for="r in recent" :key="r"><button type="button" @click="show(r)">@include('partials.icon', ['i' => 'history', 'c' => 'w-3.5 h-3.5 faint']) <span x-text="r"></span></button></template>
                                </div>
                            </div>
                        </template>
                        <div class="search-group">
                            <div class="search-group-head"><span>Разделы</span></div>
                            <div class="search-chips">
                                @foreach ($quick as $it)
                                    <a href="{{ $it['href'] }}">@include('partials.icon', ['i' => $it['icon'], 'c' => 'w-3.5 h-3.5 faint']) {{ $it['label'] }}</a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </template>

                <template x-if="res && q.trim().length >= 2">
                    <div role="listbox" aria-label="Результаты">
                        <p class="text-sm muted px-3 pt-2 pb-1" x-show="res.swapped" x-cloak>По запросу как есть пусто, показываем «<span class="font-semibold text-[var(--text)]" x-text="res.swapped"></span>».</p>
                        <template x-for="g in res.groups" :key="g.key">
                            <div class="search-group">
                                <div class="search-group-head"><span x-text="g.label"></span><a x-show="g.more" :href="g.more" @click="remember()">все <span x-text="g.count"></span> →</a></div>
                                <template x-for="it in g.items" :key="it.url">
                                    <a :href="it.url" class="search-hit" :class="idx(it) === active && 'is-active'" role="option" :aria-selected="idx(it) === active"
                                       :target="it.external ? '_blank' : null" :rel="it.external ? 'noopener' : null" @mouseenter="active = idx(it)" @click="remember()">
                                        <template x-if="it.mark"><span x-html="it.mark"></span></template>
                                        <template x-if="!it.mark"><span class="icon-tile" x-html="icons[it.type]"></span></template>
                                        <span class="min-w-0"><span class="search-hit-title" x-html="it.title_html"></span><span class="search-hit-sub" x-text="it.sub"></span></span>
                                        <span class="search-go">@include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</span>
                                    </a>
                                </template>
                            </div>
                        </template>
                        <div class="px-3 py-8 text-center" x-show="!res.total" x-cloak>
                            <p class="font-semibold">Ничего не нашлось</p>
                            <p class="text-sm muted mt-1">Попробуйте одно слово или начало слова.</p>
                        </div>
                        <a :href="pageUrl" x-show="res.total" class="search-hit mt-1 border-t border-[var(--line)] !rounded-none" @click="remember()">
                            <span class="icon-tile">@include('partials.icon', ['i' => 'search', 'c' => 'w-[18px] h-[18px]'])</span>
                            <span class="font-semibold">Все результаты <span class="faint tabular" x-text="res.total"></span></span>
                        </a>
                    </div>
                </template>
            </div>

            <div class="search-foot"><span>↑↓ — выбрать</span><span>Enter — открыть</span><span class="ml-auto">⌘K или / — отовсюду</span></div>
        </div>
    </div>
</template>
</div>
