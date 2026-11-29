{{-- A140 · Плашка «beta» у логотипа (админка → Сайт → Основное → «Плашка beta»).
     Наведение / фокус / тап — подсказка из настройки beta.text. Вынесена из <a class="logo">, чтобы не вкладывать кнопку в ссылку. --}}
@if (settings('beta.enabled'))
    <span class="beta" x-data="{ o: false }" @pointerenter="$event.pointerType === 'mouse' && (o = true)" @pointerleave="$event.pointerType === 'mouse' && (o = false)" @click.outside="o = false" @keydown.escape.window="o = false">
        <button type="button" class="beta-badge" @click="o = true" @focus="o = true" @blur="o = false" :aria-expanded="o" aria-describedby="{{ $tipId ?? 'beta-tip' }}">{{ settings('beta.label') ?: 'beta' }}</button>
        <span id="{{ $tipId ?? 'beta-tip' }}" role="tooltip" class="beta-tip" x-show="o" x-cloak x-transition:enter="beta-tip-enter" x-transition:enter-start="beta-tip-from" x-transition:leave="beta-tip-enter" x-transition:leave-end="beta-tip-from">
            <b>Портал в разработке</b>
            {{ settings('beta.text') }}
        </span>
    </span>
@endif
