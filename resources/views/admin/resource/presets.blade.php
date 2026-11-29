{{-- A180 · «Заполнить из справочника»: поиск по справочнику ресурса, выбор подставляет поля формы (Alpine presetFill). --}}
{{-- Новая запись — заменяет всё; правка — только пустые поля, если не отмечено «заменить заполненные». --}}
<section class="card p-5 preset-fill" x-data="presetFill(@js($presets['items']), @js(! $model))" @keydown.escape="open = false">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="font-display font-bold text-lg flex items-center gap-2">@include('partials.icon', ['i' => 'spark', 'c' => 'w-5 h-5 text-[var(--brand-1)]']) {{ $presets['label'] ?? 'Заполнить из справочника' }}</p>
            <p class="faint text-xs mt-1">{{ $presets['help'] ?? 'Выберите из списка — поля ниже заполнятся сами, их можно поправить перед сохранением.' }}</p>
        </div>
        @if ($model)
            <label class="flex items-center gap-2 text-xs faint cursor-pointer select-none"><input type="checkbox" x-model="replace" class="accent-[var(--brand-1)]"> заменить и заполненные поля</label>
        @endif
    </div>
    <div class="relative mt-3" @click.outside="open = false">
        <input type="search" class="input" role="combobox" aria-autocomplete="list" :aria-expanded="open" aria-controls="preset-list" autocomplete="off"
               placeholder="{{ $presets['placeholder'] ?? 'Начните вводить название…' }}"
               x-model="q" @focus="open = true" @input="open = true; active = 0"
               @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="list[active] && choose(list[active])">
        <ul id="preset-list" role="listbox" x-show="open && list.length" x-cloak
            class="absolute z-30 inset-x-0 mt-1 max-h-80 overflow-auto rounded-2xl border border-[var(--line)] bg-[var(--card)] p-1 shadow-xl">
            <template x-for="(it, i) in list" :key="it.key">
                <li role="option" :aria-selected="i === active">
                    <button type="button" @click="choose(it)" @mouseenter="active = i"
                            class="w-full flex items-center justify-between gap-3 px-3 py-2 rounded-xl text-left text-sm" :class="i === active && 'bg-[var(--card-2)]'">
                        <span x-text="it.label" :class="it.taken && 'faint'"></span>
                        <span class="text-xs faint shrink-0" x-text="it.taken ? 'уже есть' : it.hint"></span>
                    </button>
                </li>
            </template>
        </ul>
        <p x-show="open && q && !list.length" x-cloak class="faint text-xs mt-2">В справочнике не нашлось — заполните поля вручную.</p>
    </div>
    <p x-show="done" x-cloak x-text="done" class="text-sm mt-3" :class="warn ? 'text-[var(--warn)]' : 'text-[var(--ok)]'" role="status"></p>
</section>
