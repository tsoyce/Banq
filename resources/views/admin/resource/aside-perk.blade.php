{{-- A288 · Справа от формы плюшки: где она есть и на каких условиях. Отдельная форма — сохраняется своей кнопкой. --}}
<section class="card p-5" x-data="perkLinks(@js($rows), @js(route('admin.blog.lookup')), @js(\App\Models\Perk::LINKABLE))">
    <form method="POST" action="{{ route('admin.perks.links', $perk) }}" @input="dirty = true">
        @csrf @method('PUT')
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-display font-bold text-lg">Где есть <span class="faint tabular" x-text="rows.length"></span></h2>
            <button class="btn btn-primary !py-1.5 text-sm">Сохранить<span x-show="dirty" x-cloak>&nbsp;•</span></button>
        </div>
        <p class="text-xs muted mt-1">Карта, пакет, уровень карты, платёжная система или банк. Плюшка уровня или системы видна у всех их карт.</p>

        <div class="relative mt-4" @click.outside="open = false">
            <input x-model="q" @input.debounce.250ms="search()" @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter.prevent="add(found[active])"
                   class="input !py-2.5" placeholder="+ Visa Infinite, Halyk Gold, пакет…" aria-label="Добавить, где есть плюшка">
            <div class="ed-menu w-full max-h-72 overflow-y-auto" x-show="open && found.length" x-cloak>
                <template x-for="(it, n) in found" :key="it.key">
                    <button type="button" @click="add(it)" :disabled="has(it.key)" :class="[has(it.key) && 'opacity-40', n === active && 'is-active']">
                        <span class="chip !py-0 !text-[0.68rem] shrink-0" x-text="it.label"></span><span class="min-w-0"><b class="block truncate" x-text="it.title"></b><span class="hint truncate" x-text="it.sub"></span></span>
                    </button>
                </template>
            </div>
        </div>

        <div class="mt-3 grid gap-2">
            <template x-for="(r, i) in rows" :key="r.key">
                <div class="plate p-3 space-y-2">
                    <input type="hidden" :name="`links[${i}][key]`" :value="r.key">
                    <div class="flex items-start gap-2">
                        <span class="min-w-0 flex-1"><span class="text-[0.68rem] font-semibold uppercase tracking-wider muted block" x-text="r.label"></span><b class="block truncate" x-text="r.title"></b><span class="text-xs muted" x-text="r.sub"></span></span>
                        <button type="button" class="btn btn-ghost !p-1.5" @click="remove(i)" aria-label="Убрать">@include('partials.icon', ['i' => 'x', 'c' => 'w-4 h-4'])</button>
                    </div>
                    <div class="flex flex-wrap gap-x-4 gap-y-2 items-center">
                        <label class="flex items-center gap-2 text-sm muted"><input type="number" min="0" max="999" class="input !py-1.5 !w-20 text-sm tabular" :name="`links[${i}][visits]`" x-model="r.visits" :disabled="r.unlimited" placeholder="—" aria-label="Проходов в год"> проходов в год</label>
                        <label class="flex items-center gap-2 text-sm"><input type="hidden" :name="`links[${i}][unlimited]`" :value="r.unlimited ? 1 : 0"><input type="checkbox" x-model="r.unlimited"> безлимит</label>
                    </div>
                    <input class="input !py-1.5 text-sm" maxlength="255" :name="`links[${i}][terms]`" x-model="r.terms" placeholder="Условия: гость платно, при обороте от…">
                </div>
            </template>
            <p x-show="!rows.length" class="faint text-sm">Пока нигде.</p>
        </div>
    </form>
</section>
