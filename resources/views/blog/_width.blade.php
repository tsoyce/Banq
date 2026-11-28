{{-- A59 · Переключатель ширины текста (ПК): обычная · широкая · во весь экран. Выбор читателя запоминается (localStorage banq.read)
     и важнее настройки материала. Разметка-обёртка — .post-wrap[data-width]; скрипт до отрисовки — в _width-init. --}}
<div class="read-width" role="group" aria-label="Ширина текста" x-data>
    @foreach ([['standard', 'Обычная ширина', 'M8 5v14M16 5v14'], ['wide', 'Широкая', 'M5 5v14M19 5v14M9 12h6'], ['full', 'Во весь экран', 'M4 9V5h4M20 9V5h-4M4 15v4h4M20 15v4h-4']] as [$w, $label, $d])
        <button type="button" @click="$store.readWidth.set('{{ $w }}')" :aria-pressed="$store.readWidth.value === '{{ $w }}'" title="{{ $label }}" aria-label="{{ $label }}">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $d }}"/></svg>
        </button>
    @endforeach
</div>
