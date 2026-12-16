{{-- A441 · Колонка «Добавить» в таблице сравнения: окно поиска по виду продукта прямо на странице (Alpine comparePick),
     без JS и у видов без поиска — ссылка в каталог. $type — CompareType, $ids — выбранные, $plate — классы плашки (у карт — пропорции пластика). --}}
<div x-data="comparePick('{{ route('compare.pick', $type->key()) }}', '{{ $type->store() }}', @js($ids->values()))">
    <a href="{{ $type->catalogUrl() }}" class="plate grid place-items-center gap-2 p-5 text-center !normal-case !tracking-normal hover:bg-[var(--line)] transition {{ $plate ?? '' }}"
       @if ($type->pickable()) @click.prevent="show()" aria-haspopup="dialog" @endif>
        @include('partials.icon', ['i' => 'plus', 'c' => 'w-5 h-5']) <span class="text-sm font-semibold text-[var(--text)]">Добавить {{ $type->accusative() }}</span></a>
    @if ($type->pickable())
    <template x-teleport="body">
        <div class="search-overlay" x-show="open" x-cloak x-transition.opacity.duration.200ms @keydown.escape.prevent.stop="hide()" @click.self="hide()">
            <div class="search-box cmp-pick" role="dialog" aria-modal="true" aria-label="Добавить в сравнение" x-trap.noscroll="open">
                <form class="search-input-row" @submit.prevent="choose()">
                    @include('partials.icon', ['i' => 'search', 'c' => 'w-5 h-5 faint shrink-0'])
                    <input x-ref="q" x-model="q" type="search" autocomplete="off" spellcheck="false" enterkeyhint="go"
                           @input.debounce.180ms="load()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
                           placeholder="{{ in_array($type->key(), ['banks', 'payment-systems'], true) ? 'Название' : 'Название или банк' }}" aria-label="Что добавить">
                    <span class="search-spin" x-show="loading" x-cloak></span>
                    <button type="button" class="sm:hidden text-sm font-semibold muted px-1" @click="hide()">Отмена</button>
                    <kbd class="hidden sm:inline-flex" @click="hide()">Esc</kbd>
                </form>
                <div class="search-body" role="listbox" aria-label="{{ $type->label() }}">
                    <template x-for="(it, i) in items" :key="it.id">
                        <button type="button" class="search-hit w-full text-left" :class="i === active && 'is-active'" role="option" :aria-selected="i === active"
                                @mouseenter="active = i" @click="choose(it)">
                            <span class="bank-mark" :style="'--c: ' + it.color" x-text="it.code"></span>
                            <span class="min-w-0"><span class="search-hit-title" x-text="it.title"></span><span class="search-hit-sub" x-text="it.sub"></span></span>
                            <span class="search-go">@include('partials.icon', ['i' => 'plus', 'c' => 'w-4 h-4'])</span>
                        </button>
                    </template>
                    <div class="px-3 py-8 text-center" x-show="!loading && !items.length" x-cloak>
                        <p class="font-semibold">Ничего не нашлось</p>
                    </div>
                </div>
                <div class="search-foot"><a href="{{ $type->catalogUrl() }}" class="hover:text-[var(--text)]">Весь каталог →</a><span class="ml-auto hidden sm:inline">↑↓ и Enter</span></div>
            </div>
        </div>
    </template>
    @endif
</div>
