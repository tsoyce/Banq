{{-- A09 · Макет админки. A24: поиск ⌘K, мобильное меню. A70: меню из App\Admin\Navigation — группы сворачиваются,
     режим «только иконки» (запоминается в браузере), хлебные крошки, бейджи очередей; палитра ⌘K ищет и страницы, и записи.
     A332: тёмная панель меню; в режиме иконок — значок группы и выпадающее подменю; верхняя стеклянная панель
     (крошки, страна, поиск, тема); уведомления — тостами справа внизу; $wide — страница во всю ширину (таблицы).
     A580: меню-аккордеон, одно подменю для иконок, выезжающая панель на телефоне, аватар из профиля. --}}
<!DOCTYPE html>
<html lang="ru" data-theme="{{ settings('theme.default', 'light') }}" style="--cur-sym: '{{ currency_symbol() }}'">
<head>@include('partials.head', ['title' => ($title ?? 'Админка')])</head>
@php
    $nav = app(\App\Admin\Navigation::class);
    $role = auth()->user()->role;
    $navGroups = $nav->groups();
    $crumb = $nav->current();
    $onDashboard = request()->routeIs('admin.dashboard');
    $scope = app(\App\Support\AdminScope::class);
    $scopeCountries = $scope->countries();
    $scopeSel = $scope->selected();
@endphp
<body x-data="adminNav(@js($crumb[0]['key'] ?? null))">
@include('partials.backdrop')
<div class="admin-shell min-h-dvh grid" :class="mini && 'is-compact'">
    {{-- Мобильная шапка --}}
    <div class="lg:hidden flex items-center gap-3 p-4 pb-0">
        <button class="btn btn-ghost !p-2.5" @click="mobile = true" :aria-expanded="mobile" aria-controls="admin-side" aria-label="Меню">@include('partials.icon', ['i' => 'menu'])</button>
        @include('partials.logo')
        <button class="btn btn-ghost !p-2.5 ml-auto" @click="$dispatch('palette')" aria-label="Поиск">@include('partials.icon', ['i' => 'search'])</button>
    </div>
    {{-- A580 · Меню-аккордеон: открыт один раздел (текущий), подпункты — текстом по тонкой ветке, без своих значков.
         На телефоне — выезжающая панель поверх страницы, а не блок, сдвигающий её вниз.
         В режиме «только иконки» подменю одно на всё меню и живёт вне прокручиваемой панели (.admin-fly ниже). --}}
    <div class="admin-side-dim lg:hidden" x-show="mobile" x-cloak x-transition.opacity @click="mobile = false" aria-hidden="true"></div>
    <aside id="admin-side" class="admin-side" :class="mobile && 'is-open'" @keydown.escape.window="mobile = false; closeFly()">
        <div class="admin-panel">
            <div class="admin-panel-top">
                <span class="admin-side-logo">@include('partials.logo')</span>
                <a href="{{ url('/') }}" class="admin-side-mark" aria-label="{{ settings('site.name') }}" title="{{ settings('site.name') }}"><img src="{{ asset('images/brand/ta.svg') }}" alt="" width="20" height="12"></a>
                <button type="button" class="admin-side-toggle hidden lg:grid" @click="toggleCompact()" :aria-pressed="compact" :title="compact ? 'Развернуть меню' : 'Только иконки'" aria-label="Режим меню">
                    @include('partials.icon', ['i' => 'menu', 'c' => 'w-[18px] h-[18px]'])
                </button>
                <button type="button" class="admin-side-toggle lg:hidden" @click="mobile = false" aria-label="Закрыть меню">@include('partials.icon', ['i' => 'x', 'c' => 'w-[18px] h-[18px]'])</button>
            </div>
            <button type="button" class="admin-side-search" @click="mobile = false; $dispatch('palette')" title="Поиск и переход · ⌘K">
                @include('partials.icon', ['i' => 'search', 'c' => 'w-4 h-4 shrink-0']) <span class="admin-side-text">Поиск</span> <kbd class="admin-side-text ml-auto mono text-[11px]">⌘K</kbd>
            </button>
            <nav class="admin-nav" aria-label="Разделы админки">
                @if ($role !== 'moderator')<a href="{{ route('admin.dashboard') }}" class="admin-head {{ $onDashboard ? 'is-on' : '' }}" title="Обзор" @if ($onDashboard) aria-current="page" @endif>
                    <span class="admin-head-icon">@include('partials.icon', ['i' => 'home', 'c' => 'w-[18px] h-[18px]'])</span> <span class="admin-side-text">Обзор</span>
                </a>@endif{{-- A621 · у модератора обзора нет --}}
                @foreach ($navGroups as $g)
                    @php
                        $groupBadge = collect($g['items'])->sum('badge');
                        $groupOn = collect($g['items'])->contains('active', true);
                    @endphp
                    <div class="admin-group {{ $groupOn ? 'is-on' : '' }}" :class="isOpen('{{ $g['key'] }}') && 'is-open'" data-group="{{ $g['key'] }}">
                        <button type="button" class="admin-head" @click="toggle('{{ $g['key'] }}', $el)" @mouseenter="hover('{{ $g['key'] }}', $el)" @mouseleave="unhover()"
                                :aria-expanded="mini ? flyKey === '{{ $g['key'] }}' : isOpen('{{ $g['key'] }}')" aria-controls="ag-{{ $g['key'] }}" title="{{ $g['label'] }}">
                            <span class="admin-head-icon">@include('partials.icon', ['i' => $g['icon'], 'c' => 'w-[18px] h-[18px]'])@if ($groupBadge)<i class="admin-dot"></i>@endif</span>
                            <span class="admin-side-text mr-auto">{{ $g['label'] }}</span>
                            @if ($groupBadge)<span class="admin-side-text admin-badge">{{ $groupBadge }}</span>@endif
                            <svg class="admin-side-text admin-chev" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 4 4 4-4 4"/></svg>
                        </button>
                        <div class="admin-group-body" id="ag-{{ $g['key'] }}" :inert="mini || !isOpen('{{ $g['key'] }}')">
                            <div class="admin-group-in">@include('layouts.admin-nav-items', ['items' => $g['items']])</div>
                        </div>
                    </div>
                @endforeach
            </nav>
            <div class="admin-side-foot">
                <a href="{{ route('admin.changelog') }}" class="admin-side-ver" title="Версия сайта и что нового">@include('partials.icon', ['i' => 'clock', 'c' => 'w-4 h-4 shrink-0']) <span class="admin-side-text">v{{ banq_version() }}</span></a>{{-- A110 --}}
                <div class="admin-side-user">
                    {{-- A580 · аватар из профиля (своё фото или из TSOY ID), а не буква --}}
                    <a href="{{ route('account.index') }}" class="admin-side-me" title="Личный кабинет">
                        @include('partials.avatar', ['u' => auth()->user(), 'c' => '!w-9 !h-9 text-sm shrink-0'])
                        <span class="admin-side-text min-w-0"><span class="block truncate">{{ auth()->user()->name }}</span><span class="admin-side-role text-xs block">{{ mb_strtolower(\App\Support\StaffAccess::ROLES[$role] ?? $role) }}</span></span>
                    </a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="admin-side-btn" aria-label="Выйти" title="Выйти">@include('partials.icon', ['i' => 'logout', 'c' => 'w-[18px] h-[18px]'])</button></form>
                </div>
            </div>
        </div>
    </aside>
    {{-- A580 · Подменю режима «только иконки»: одно, поверх всего, вне прокручиваемой панели --}}
    <div class="admin-fly" x-show="mini && flyKey" x-cloak x-ref="fly" :style="{ top: flyTop + 'px' }" @mouseenter="hover(flyKey)" @mouseleave="unhover()" @click.outside="flyPinned && !$event.target.closest('.admin-head') && closeFly()">
        @foreach ($navGroups as $g)
            <div x-show="flyKey === '{{ $g['key'] }}'" role="group" aria-label="{{ $g['label'] }}">
                <p class="admin-fly-title">{{ $g['label'] }}</p>
                @include('layouts.admin-nav-items', ['items' => $g['items']])
            </div>
        @endforeach
    </div>
    <div class="admin-main min-w-0">
        {{-- A332 · Верхняя панель: крошки, страна, поиск, тема, сайт --}}
        <header class="admin-top">
            @if ($onDashboard)<span></span>@else
            <nav class="admin-crumbs" aria-label="Хлебные крошки">
                <a href="{{ \App\Support\StaffAccess::home(auth()->user()) }}">Админка</a>
                @if ($crumb)
                    <span aria-hidden="true">›</span><span>{{ $crumb[0]['label'] }}</span>
                    <span aria-hidden="true">›</span>
                    @if (isset($crumbTail))<a href="{{ $crumb[1]['url'] }}">{{ $crumb[1]['label'] }}</a><span aria-hidden="true">›</span><span class="truncate" aria-current="page">{{ $crumbTail }}</span>
                    @else<span aria-current="page">{{ $crumb[1]['label'] }}</span>@endif
                @elseif (isset($title))
                    <span aria-hidden="true">›</span><span aria-current="page">{{ $title }}</span>
                @endif
            </nav>
            @endif
            <div class="admin-top-tools">
                {{-- A46 · Страна: сужает списки, таблицы и выгрузки; сотрудник видит только свои страны (App\Support\AdminScope) --}}
                @if ($scopeCountries->count() > 1 || $scope->isRestricted())
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                        <button type="button" class="admin-top-btn" @click="open = !open" :aria-expanded="open" aria-haspopup="true" title="Страна в админке">
                            @if ($scopeSel){!! $scopeSel->flagImg('h-4', true) !!} <span class="hidden sm:inline">{{ $scopeSel->name }}</span>
                            @else @include('partials.icon', ['i' => 'globe', 'c' => 'w-4 h-4']) <span class="hidden sm:inline">{{ $scope->isRestricted() ? 'Все мои' : 'Все страны' }}</span>@endif
                            <svg class="w-3 h-3 faint" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg>
                        </button>
                        <form method="POST" action="{{ route('admin.country') }}" class="admin-menu" x-show="open" x-cloak x-transition.opacity aria-label="Страна в админке">
                            @csrf <input type="hidden" name="_back" value="{{ request()->fullUrl() }}">
                            @if ($scopeCountries->count() > 1)
                                <button name="country" value="" class="{{ $scopeSel ? '' : 'is-on' }}" @unless ($scopeSel) aria-current="true" @endunless>
                                    @include('partials.icon', ['i' => 'globe', 'c' => 'w-4 h-4']) {{ $scope->isRestricted() ? 'Все мои' : 'Все страны' }}
                                </button>
                            @endif
                            @foreach ($scopeCountries as $sc)
                                <button name="country" value="{{ $sc->id }}" class="{{ $scopeSel?->is($sc) ? 'is-on' : '' }}" @if ($scopeSel?->is($sc)) aria-current="true" @endif>
                                    {!! $sc->flagImg('h-4', true) !!} {{ $sc->name }}
                                </button>
                            @endforeach
                        </form>
                    </div>
                @endif
                <button type="button" class="admin-top-btn hidden md:inline-flex" @click="$dispatch('palette')" title="Поиск и переход">@include('partials.icon', ['i' => 'search', 'c' => 'w-4 h-4']) <kbd class="mono text-[11px] faint">⌘K</kbd></button>
                @include('partials.theme-toggle')
                <x-add-menu admin />{{-- A576 · из любого места админки — сразу в редактор; A578 · меню «Добавить», и в самом редакторе: следующая страница или вклад --}}
                <a href="{{ url('/') }}" class="admin-top-btn" title="Открыть сайт" target="_blank" rel="noopener">@include('partials.icon', ['i' => 'external', 'c' => 'w-4 h-4']) <span class="hidden sm:inline">Сайт</span></a>
            </div>
        </header>
        <main class="admin-content {{ ($wide ?? false) ? 'is-wide' : '' }}">
            @if ($role === 'tester')<div class="card px-5 py-4 text-sm muted" role="note">Вы смотрите админку как тестер: всё открыто на просмотр, сохранить ничего нельзя.</div>@endif{{-- A621 --}}
            @error('bulk')<div class="card px-5 py-4 text-sm error" role="alert">{{ $message }}</div>@enderror
            @yield('content')
        </main>
    </div>
</div>

{{-- A332 · Уведомления: session('status') и window 'toast' (таблицы, действия без перезагрузки) --}}
<div class="toaster" x-data="toaster()" @toast.window="push($event.detail)" aria-live="polite">
    @if (session('status'))
        <div class="toast" x-data="{ on: true }" x-init="setTimeout(() => on = false, 5200)" x-show="on" x-transition.opacity role="status">
            @include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4 shrink-0 text-[var(--ok)]']) <span>{{ session('status') }}</span>
            <button type="button" class="toast-x" @click="on = false" aria-label="Закрыть">@include('partials.icon', ['i' => 'x', 'c' => 'w-3.5 h-3.5'])</button><i class="toast-bar"></i>
        </div>
    @endif
    <template x-for="t in items" :key="t.id">
        <div class="toast" role="status" x-transition.opacity>
            <span x-text="t.text"></span>
            <button type="button" class="toast-x" @click="drop(t.id)" aria-label="Закрыть">@include('partials.icon', ['i' => 'x', 'c' => 'w-3.5 h-3.5'])</button><i class="toast-bar"></i>
        </div>
    </template>
</div>

{{-- A24 · Палитра поиска ⌘K / Ctrl+K. A70: разделы и действия — сразу, записи — с сервера. --}}
@php
    $palettePages = collect($nav->items())->reject(fn ($it) => $it['soon'])->map(fn ($it) => ['title' => $it['label'], 'sub' => $it['group'], 'url' => $it['url'], 'keywords' => $it['keywords']])
        ->when($role !== 'moderator', fn ($c) => $c->prepend(['title' => 'Обзор', 'sub' => 'Админка', 'url' => route('admin.dashboard'), 'keywords' => 'дашборд главная статистика']))->values();
    $paletteActions = collect($nav->quickActions())->map(fn ($a) => ['title' => $a['label'], 'sub' => 'Создать', 'url' => $a['url'], 'keywords' => 'создать добавить новый'])->values();
@endphp
<div x-data="adminPalette('{{ route('admin.search') }}', @js($palettePages), @js($paletteActions))" @palette.window="show()" @keydown.window.prevent.meta.k="show()" @keydown.window.prevent.ctrl.k="show()" @keydown.escape.window="open = false"
     x-show="open" x-cloak class="fixed inset-0 z-50 flex items-start justify-center pt-[12vh] px-4" style="background: color-mix(in oklab, var(--bg) 60%, transparent); backdrop-filter: blur(6px)">
    <div class="card w-full max-w-xl p-2 shadow-2xl" @click.outside="open = false" role="dialog" aria-label="Поиск по админке">
        <label class="flex items-center gap-3 px-3">
            @include('partials.icon', ['i' => 'search', 'c' => 'w-5 h-5 faint'])
            <input x-ref="q" x-model="q" @input.debounce.200ms="search()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="go()"
                   class="flex-1 bg-transparent py-3 outline-none text-[15px]" placeholder="Раздел, банк, публикация, карта, e-mail…" aria-label="Поиск по админке">
            <kbd class="chip !py-0 !px-1.5 mono text-[11px] faint">Esc</kbd>
        </label>
        <ul class="max-h-[55vh] overflow-y-auto border-t border-[var(--line)] pt-1" x-show="items.length" role="listbox">
            <template x-for="(it, i) in items" :key="it.type + it.url">
                <li><a :href="it.url" class="flex items-center gap-3 px-3 py-2.5 rounded-xl" :class="i === active ? 'bg-[var(--card-2)]' : ''" :data-active="i === active ? '' : null" @mouseenter="active = i">
                    <span class="chip !py-0 text-[11px] shrink-0 min-w-[5.5rem] justify-center" :class="it.type === 'Действие' ? '!text-[var(--brand-1)]' : ''" x-text="it.type"></span>
                    <span class="min-w-0"><span class="font-semibold block truncate" x-text="it.title"></span><span class="faint text-xs block truncate" x-text="it.sub"></span></span>
                </a></li>
            </template>
        </ul>
        <p class="faint text-sm px-3 py-3" x-show="q.length > 1 && !items.length && !loading">Ничего не нашлось</p>
        <p class="faint text-xs px-3 pt-2 pb-1 flex gap-4"><span>↑↓ — выбрать</span><span>Enter — открыть</span><span class="ml-auto">⌘K / Ctrl+K — отовсюду</span></p>
    </div>
</div>
</body>
</html>
