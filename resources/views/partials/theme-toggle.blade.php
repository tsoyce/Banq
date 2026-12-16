<button type="button" x-data @click="$store.theme.toggle($event)" class="btn btn-ghost !p-2.5 theme-toggle" :aria-label="$store.theme.value === 'dark' ? 'Светлая тема' : 'Тёмная тема'" :title="$store.theme.value === 'dark' ? 'Светлая тема' : 'Тёмная тема'" aria-label="Сменить тему">{{-- A512 --}}
    <span x-show="$store.theme.value === 'dark'">@include('partials.icon', ['i' => 'sun', 'c' => 'w-[18px] h-[18px]'])</span>
    <span x-show="$store.theme.value !== 'dark'">@include('partials.icon', ['i' => 'moon', 'c' => 'w-[18px] h-[18px]'])</span>
</button>
