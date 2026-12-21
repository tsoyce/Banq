{{-- A13 · Макет витрины v2: тёмная лента-тикер, шапка с пилюлями, левое меню, контент. --}}
<!DOCTYPE html>
<html lang="ru" data-theme="{{ settings('theme.default', 'light') }}" data-currency="{{ currency_symbol() }}" style="--cur-sym: '{{ currency_symbol() }}'" data-compare="{{ app(\App\Services\Compare\CompareRegistry::class)->forRequest(request())->key() }}">
<head>
    @include('partials.head')
    @stack('head'){{-- A37 · RSS, Open Graph публикации --}}
    {{ app(\App\Services\Ads\Snippets::class)->render('head') }}{{-- A50 · коды и счётчики --}}
</head>
<body x-data>
{{ app(\App\Services\Ads\Snippets::class)->render('body_start') }}

{{-- A28 · Сообщение после действия (сохранено, добавлено в избранное…) --}}
@if (session('status'))
    <div class="toast" role="status" x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 3200)" x-transition.opacity.duration.300ms>
        @include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4']) {{ session('status') }}
    </div>
@endif

{{-- Лента: страна + бегущая строка (A40: тип контента — админка «Бегущая строка») --}}
<div class="topline text-[13px]">
    <div class="mx-auto max-w-[1440px] px-4 lg:px-6 h-11 flex items-center gap-4">
        @include('partials.country-switch')
        @include('partials.ticker')
        <a href="{{ route('ratings') }}" class="hidden md:inline-flex items-center gap-1 rounded-full bg-white/10 px-3 py-1 font-semibold whitespace-nowrap" style="color: #fdba74">народный рейтинг →</a>
    </div>
</div>

{{-- A57 · Шапка: кнопка меню (режимы на ПК, выезжающее меню на телефоне), лого, пилюли разделов, действия --}}
@php($cmpPage = request()->routeIs('compare.*', 'deposits.compare', 'cards.compare'))
@php($navSide = \App\Support\Navigation::side())
<header class="site-header" x-data="{ s: false }" @scroll.window.throttle.100ms="s = scrollY > 50" :class="s && 'is-scrolled'">
    <div class="header-row">
        <button type="button" class="nav-toggle" :class="$store.nav.drawer && 'is-open'" @click="$store.nav.toggle()" :aria-expanded="$store.nav.drawer" :aria-label="$store.nav.label()" :title="$store.nav.label()">
            <i></i><i></i><i></i>
        </button>
        {{-- A502 · облако группы TSOY привязано к логотипу: наведение открывает, щелчок ведёт на главную, стрелка — для касания. A480: была отдельная кнопка. --}}
        <tsoy-group look="logo" here="tsoy-in" @auth name="{{ \Illuminate\Support\Str::before(trim(auth()->user()->name), ' ') }}" @endauth>@include('partials.logo')</tsoy-group>
        @include('partials.beta-badge')
        <nav class="header-pills" aria-label="Главные разделы">
            @foreach (\App\Support\Navigation::header() as $i => $it)
                <a href="{{ $it['href'] }}" class="pill {{ $it['active'] ? 'is-active' : '' }} " @if ($it['color']) style="--c: {{ $it['color'] }}" @endif>@include('partials.icon', ['i' => $it['icon']]) {{ $it['label'] }}@if ($it['key'] === 'compare') <span class="chip !py-0 !px-1.5 !text-[0.7rem]" x-data x-show="$store.compareAll.count" x-text="$store.compareAll.count" x-cloak></span>@endif</a>
            @endforeach
        </nav>
        <div class="ml-auto flex items-center gap-2">
            {{-- A272 · поиск: без JS — ссылка на /search, с JS — окно поиска --}}
            <a href="{{ route('search') }}" class="search-trigger" aria-label="Поиск по сайту" title="Поиск · ⌘K или /" @click.prevent="$dispatch('search-open')">@include('partials.icon', ['i' => 'search', 'c' => 'w-[18px] h-[18px] shrink-0'])<span class="search-trigger-text">Поиск</span><kbd x-text="/Mac|iP(hone|ad)/.test(navigator.platform) ? '⌘K' : 'Ctrl K'">⌘K</kbd></a>
            @include('partials.theme-toggle')
            @auth
                @php($me = auth()->user())
                @if ($me->isStaff())
                    <a href="{{ route('admin.resource.create', 'posts') }}" class="btn btn-ghost !p-2.5" aria-label="Написать публикацию" title="Написать публикацию">@include('partials.icon', ['i' => 'pen', 'c' => 'w-[18px] h-[18px]'])</a>{{-- A576 · с сайта в редактор — один щелчок --}}
                @endif
                @if ($me->isStaff())
                    <a href="{{ route('admin.dashboard') }}" class="btn btn-ghost !p-2.5 hidden xl:inline-flex" aria-label="Админка" title="Админка">@include('partials.icon', ['i' => 'shield', 'c' => 'w-[18px] h-[18px]'])</a>{{-- A500: значок вместо подписи --}}
                @endif
                {{-- A28 · меню пользователя: кабинет, профиль, избранное, настройки, выход --}}
                <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
                    <button type="button" class="flex items-center rounded-full p-1 hover:bg-[var(--card)] transition" @click="open = !open" :aria-expanded="open" aria-haspopup="menu" aria-label="{{ $me->name }}" title="{{ $me->name }}">{{-- A500: в шапке только аватар, имя — в меню --}}
                        @include('partials.avatar', ['u' => $me, 'c' => '!w-9 !h-9 text-sm'])
                    </button>
                    <div class="pop" x-show="open" x-cloak x-transition.origin.top.right role="menu">
                        <div class="px-3 pt-2 pb-3 border-b border-[var(--line)] mb-1">
                            <p class="font-semibold truncate">{{ $me->name }}</p>
                            <p class="text-xs muted truncate">{{ $me->email }}</p>
                        </div>
                        @if ($me->isStaff())<a href="{{ route('admin.resource.create', 'posts') }}" role="menuitem">@include('partials.icon', ['i' => 'pen', 'c' => 'w-[18px] h-[18px] muted']) Написать публикацию</a>@endif
                        <a href="{{ route('account.index') }}" role="menuitem">@include('partials.icon', ['i' => 'grid', 'c' => 'w-[18px] h-[18px] muted']) Личный кабинет</a>
                        @if ($me->username)<a href="{{ route('profile.show', $me->username) }}" role="menuitem">@include('partials.icon', ['i' => 'user', 'c' => 'w-[18px] h-[18px] muted']) Мой профиль</a>@endif
                        <a href="{{ route('account.reviews') }}" role="menuitem">@include('partials.icon', ['i' => 'pen', 'c' => 'w-[18px] h-[18px] muted']) Мои отзывы</a>
                        <a href="{{ route('account.favorites') }}" role="menuitem">@include('partials.icon', ['i' => 'heart', 'c' => 'w-[18px] h-[18px] muted']) Избранное</a>
                        <a href="{{ route('account.settings') }}" role="menuitem">@include('partials.icon', ['i' => 'settings', 'c' => 'w-[18px] h-[18px] muted']) Настройки</a>
                        @if ($me->isStaff())<a href="{{ route('admin.dashboard') }}" role="menuitem">@include('partials.icon', ['i' => 'shield', 'c' => 'w-[18px] h-[18px] muted']) Админка</a>@endif
                        <form method="POST" action="{{ route('logout') }}" class="border-t border-[var(--line)] mt-1 pt-1">@csrf<button role="menuitem">@include('partials.icon', ['i' => 'logout', 'c' => 'w-[18px] h-[18px] muted']) Выйти</button></form>
                    </div>
                </div>
            @else
                <a href="{{ login_url(request()->getRequestUri()) }}" class="btn btn-ghost act-icon" title="Войти" aria-label="Войти">@include('partials.icon', ['i' => 'user', 'c' => 'w-[18px] h-[18px]'])<span class="lbl">Войти</span></a>{{-- A396 · на телефоне — только значок --}}
            @endauth
        </div>
    </div>
</header>

<div class="shell">
    {{-- A57 · Боковое меню: полное или только иконки (на ПК); на телефоне и в режиме «без меню» — выезжающее --}}
    <aside class="side" aria-label="Меню">
        <div class="side-inner space-y-6">
            @include('partials.shell.nav-list', ['groups' => $navSide])
            <div class="side-foot space-y-4 border-t border-[var(--line)] pt-4">
                @php($asidePages = \App\Models\Page::nav('aside')) {{-- A42 · страницы с местом «под левым меню» --}}
                @if ($asidePages->isNotEmpty())<div class="side-pages">@foreach ($asidePages as $np)<a href="{{ $np['url'] }}">{{ $np['title'] }}</a>@endforeach</div>@endif
                <div class="px-0.5">@include('partials.shell.nav-mode')</div>
            </div>
        </div>
    </aside>

    <main class="min-w-0 pt-2" id="main">
        @yield('content')
    </main>
</div>

@include('partials.search-palette'){{-- A272 --}}

{{-- A57 · Выезжающее меню --}}
<template x-teleport="body">
    <div x-data x-show="$store.nav.drawer" x-cloak @keydown.escape.window="$store.nav.drawer = false">
        <div class="drawer-backdrop" x-show="$store.nav.drawer" x-transition.opacity.duration.300ms @click="$store.nav.drawer = false"></div>
        <div class="drawer" x-show="$store.nav.drawer" x-trap.noscroll="$store.nav.drawer"
             x-transition:enter="drawer-enter" x-transition:enter-start="drawer-from" x-transition:leave="drawer-enter" x-transition:leave-end="drawer-from"
             role="dialog" aria-modal="true" aria-label="Меню">
            <div class="drawer-head">
                <span class="flex items-center gap-2">@include('partials.logo')@include('partials.beta-badge', ['tipId' => 'beta-tip-drawer'])</span>
                <button type="button" class="btn btn-ghost !p-2.5" @click="$store.nav.drawer = false" aria-label="Закрыть меню">@include('partials.icon', ['i' => 'x', 'c' => 'w-[18px] h-[18px]'])</button>
            </div>
            <div class="drawer-body space-y-5">
                @include('partials.shell.nav-list', ['groups' => array_merge($navSide, [['title' => 'Ещё', 'items' => array_filter([\App\Support\Navigation::item('author')])]])])
                @php($drawerPages = \App\Models\Page::nav('aside'))
                @if ($drawerPages->isNotEmpty())<div class="side-pages border-t border-[var(--line)] pt-4">@foreach ($drawerPages as $np)<a href="{{ $np['url'] }}">{{ $np['title'] }}</a>@endforeach</div>@endif
            </div>
            <div class="drawer-foot">
                <span class="hidden lg:flex items-center gap-3 text-sm muted">Вид меню @include('partials.shell.nav-mode')</span>
                <span class="lg:hidden text-sm muted">{{ settings('site.tagline') }}</span>
                @include('partials.theme-toggle')
            </div>
        </div>
    </div>
</template>

{{-- A14 · Плавающая панель сравнения (resources/js/app.js). A33: карты. A53: любой вид — $store.compareAll.current
     (последний тронутый список, иначе вид раздела из <html data-compare>); на страницах сравнения панели нет --}}
@unless ($cmpPage)
<div x-data="{ get c() { return $store.compareAll.current } }" x-show="c.items.length" x-cloak x-transition.opacity.duration.300ms class="compare-bar">
    <div class="flex items-center">
        <template x-for="i in c.items" :key="i.id">
            <span class="bank-mark" :style="'--c:' + i.color" x-text="i.code" :title="i.name"></span>
        </template>
    </div>
    <span class="cb-short text-sm font-semibold tabular whitespace-nowrap" x-text="c.items.length + '/' + c.limit"></span>
    <span class="cb-long text-sm font-semibold whitespace-nowrap" x-text="c.full ? 'Максимум ' + c.limit + ' ' + c.word(c.limit) : 'К сравнению: ' + c.items.length + ' ' + c.word(c.items.length) + ' из ' + c.limit"></span>
    <button type="button" class="text-sm opacity-60 hover:opacity-100 px-1" @click="c.clear()" aria-label="Очистить сравнение"><span class="cb-long">очистить</span><span class="cb-short">@include('partials.icon', ['i' => 'x', 'c' => 'w-4 h-4'])</span></button>
    <a :href="c.url()" class="btn btn-brand !py-2">Сравнить @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>
</div>
@endunless

{{-- A501: в подвале один знак группы — плашка «Created by TSOY»; знак TA есть в шапке, плитки T·S·O·Y убраны. A481: TSOY.IN — ядро группы. A369: был знак в линиях. A58 · Подвал: знак TA и слоган, колонки разделов, страницы проекта, соцсети, годы жизни проекта --}}
@php($N = \App\Support\Navigation::class)
<footer class="site-footer">
    <div class="card footer-card">
        <div class="footer-grid">
            <div class="footer-brand">
                <p class="footer-slogan">{{ settings('site.footer_slogan') ?: settings('site.tagline') }}</p>{{-- A186 --}}
                {{-- A55 · соцсети TSOY.IN --}}
                @include('partials.socials', ['class' => 'is-footer'])
            </div>
            @foreach ([
                ['Продукты', ['deposits', 'cards', 'packages', 'loans']],
                ['Банки и рынок', ['banks', 'payment-systems', 'ratings', 'compare']],
            ] as [$colTitle, $keys])
                <div class="footer-col">
                    <h3>{{ $colTitle }}</h3>
                    <ul>@foreach ($keys as $k)@if ($it = $N::item($k))<li>@if ($it['href'])<a href="{{ $it['href'] }}">{{ $it['label'] }}</a>@else<span class="faint">{{ $it['label'] }} · скоро</span>@endif</li>@endif @endforeach</ul>
                </div>
            @endforeach
            <div class="footer-col">
                <h3>Журнал и проект</h3>
                <ul>
                    <li><a href="{{ route('blog.index') }}">Журнал</a></li>
                    <li><a href="{{ route('author') }}">Автор</a></li>
                    @if (settings('donate.enabled', true) && settings('donate.items'))<li><a href="{{ route('author') }}#donate" class="inline-flex items-start gap-1.5">@include('partials.icon', ['i' => 'heart', 'c' => 'w-3.5 h-3.5 mt-[0.2em] flex-none text-[var(--brand-3)]']) Поддержать проект</a></li>@endif
                    @foreach (\App\Models\Page::nav('footer') as $np)<li><a href="{{ $np['url'] }}">{{ $np['title'] }}</a></li>@endforeach {{-- A42 --}}
                    <li><a href="{{ route('blog.rss') }}" class="inline-flex items-center gap-1.5">@include('partials.icon', ['i' => 'rss', 'c' => 'w-3.5 h-3.5']) RSS</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            {{-- A501: копирайт, равный названию сайта, не повторяем — название уже в шапке --}}
            @php($copy = settings('site.copyright'))
            <p>© {{ project_years() }} {{ $copy !== settings('site.name') ? $copy : '' }}@if (settings('site.contact_email')) · <a href="mailto:{{ settings('site.contact_email') }}" class="hover:text-[var(--text)]">{{ settings('site.contact_email') }}</a>@endif <a href="{{ route('changelog') }}" class="footer-ver ml-1.5" title="Что нового на сайте">v{{ banq_version() }}@if (\App\Support\Changelog::isFresh())<i aria-hidden="true"></i>@endif</a>{{-- A110 --}}</p>
            <tsoy-group look="created" lang="en" here="tsoy-in"></tsoy-group>{{-- A480 --}}
            @if (settings('site.footer_text'))<p class="max-w-xl lg:text-center">{{ settings('site.footer_text') }}</p>@endif
        </div>
    </div>
</footer>
{{-- A553 · первый экран проявляется сразу после разбора страницы, а не после загрузки скрипта сборки (на телефоне это ~0,5–1 с пустых блоков) --}}
<script>requestAnimationFrame(function () { requestAnimationFrame(function () { var h = innerHeight; document.querySelectorAll('[data-reveal]').forEach(function (el) { var r = el.getBoundingClientRect(); if (r.top < h && r.bottom > 0) el.classList.add('is-in'); }); }); });</script>
{{ app(\App\Services\Ads\Snippets::class)->render('body_end') }}
</body>
</html>
