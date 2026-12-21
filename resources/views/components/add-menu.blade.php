@props(['admin' => false])
{{-- A578 · «Добавить», как у WordPress: щелчок по кнопке — сразу новая публикация (один щелчок, A576),
     наведение или касание — меню: что ещё можно создать. Список — Navigation::quickActions (тот же, что у палитры ⌘K и обзора). --}}
@php
    $acts = collect(app(\App\Admin\Navigation::class)->quickActions());
    $groups = ['write' => null, 'catalog' => 'В каталог', 'site' => 'Сайт'];
    $first = $acts->first();
@endphp
@if ($first)
<div class="add-menu {{ $admin ? 'is-admin' : '' }}" x-data="addMenu()" @mouseenter="hover(true)" @mouseleave="hover(false)" @keydown.escape="close(true)" @click.outside="open = false" @focusout="leave($event)">
    <a href="{{ $first['url'] }}" class="{{ $admin ? 'admin-top-btn' : 'btn btn-ghost !p-2.5' }} add-menu-btn" :aria-expanded="open" aria-haspopup="menu"
       aria-label="Добавить" title="Добавить · щелчок — {{ mb_strtolower($first['short']) }}"
       @pointerdown="touch = $event.pointerType !== 'mouse'" @click="tap($event)" @keydown.down.prevent="show(true)">
        @include('partials.icon', ['i' => 'plus', 'c' => $admin ? 'w-4 h-4' : 'w-[18px] h-[18px]'])@if ($admin) <span class="hidden sm:inline">Добавить</span>@endif
    </a>
    <div class="pop add-menu-pop" x-show="open" x-cloak x-transition.opacity.duration.120ms role="menu" aria-label="Добавить">
        @foreach ($groups as $g => $label)
            @php($items = $acts->where('group', $g))
            @continue($items->isEmpty())
            @if ($label)<p class="add-menu-head">{{ $label }}</p>@endif
            @foreach ($items as $a)
                <a href="{{ $a['url'] }}" role="menuitem">@include('partials.icon', ['i' => $a['icon'], 'c' => 'w-[18px] h-[18px] muted']) {{ $a['short'] }}</a>
            @endforeach
        @endforeach
    </div>
</div>
@endif
