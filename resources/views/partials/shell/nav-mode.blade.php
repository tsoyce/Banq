{{-- A57 · Выбор вида меню: полное / только иконки / без меню (запоминается в браузере) --}}
<div class="nav-mode" role="group" aria-label="Вид меню" x-data>
    @foreach ([['full', 'Полное меню', 'M4 6h16M4 12h16M4 18h16'], ['icons', 'Только иконки', 'M4 6h3M4 12h3M4 18h3M11 6h9M11 12h5M11 18h7'], ['hidden', 'Без меню', 'M4 6h16M4 18h16M9 12h6']] as [$m, $label, $d])
        <button type="button" @click="$store.nav.set('{{ $m }}')" :aria-pressed="$store.nav.mode === '{{ $m }}'" title="{{ $label }}" aria-label="{{ $label }}">
            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="{{ $d }}"/></svg>
        </button>
    @endforeach
</div>
