{{-- A04 · Общий <head>: мета, шрифты, тема до отрисовки (без мигания), Vite. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ isset($title) ? $title.' · ' : '' }}{{ settings('site.name') }}</title>
@isset($robots)<meta name="robots" content="{{ $robots }}">{{-- A273 · страница поиска не индексируется --}}
@elseif (\App\Http\Middleware\BotThrottle::hasFilters(request()))<meta name="robots" content="noindex,follow">{{-- A401 · фильтры и сортировки не индексируются --}}
@endisset
<meta name="description" content="{{ $description ?? settings('site.description') }}">
<meta property="og:title" content="{{ $title ?? settings('site.name') }}">
<meta property="og:description" content="{{ $description ?? settings('site.description') }}">
{{-- A67 · цвет панели браузера в обеих темах, манифест со знаком TA --}}
<meta name="theme-color" content="#efeff1" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#09090b" media="(prefers-color-scheme: dark)">
{{-- A374 · раздел-каталог при нескольких странах: canonical на адрес страны и hreflang на соседние --}}
@if ($countryHead = \App\Support\CountryUrl::head())
    <link rel="canonical" href="{{ $countryHead['canonical'] }}">
    @foreach ($countryHead['alternates'] as $alt)<link rel="alternate" hreflang="{{ $alt['lang'] }}" href="{{ $alt['href'] }}">@endforeach
@elseif (isset($canonical)){{-- A597 · карточка банка, вклада, карты…: один адрес без ?country= и меток --}}
    <link rel="canonical" href="{{ $canonical }}">
@endif
<link rel="manifest" href="{{ route('manifest') }}">
@if (settings('site.favicon'))
    <link rel="icon" href="{{ settings('site.favicon') }}">
@else
    {{-- A56 · знак TA --}}
    <link rel="icon" href="{{ asset('images/brand/favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('images/brand/favicon-32.png') }}" sizes="32x32" type="image/png">
@endif
<link rel="apple-touch-icon" href="{{ brand_icon('apple-touch-icon.png') }}">{{-- A602 --}}
<meta name="apple-mobile-web-app-title" content="{{ settings('site.name') }}">
<meta property="og:site_name" content="{{ settings('site.name') }}">
<meta property="og:locale" content="ru_RU">
@unless (View::hasSection('og-image')){{-- своя картинка у публикации/страницы: @section('og-image', '1') + мета в @push('head') --}}
    <meta property="og:image" content="{{ url(settings('site.og_image') ?: asset('images/brand/og.jpg')) }}"><meta name="twitter:card" content="summary_large_image">
@endunless
{{-- A216 · шрифты Onest/JetBrains Mono — в сборке Vite (resources/css/app.css), без внешних запросов --}}
<script>
    (function () {
        var t = '{{ settings('theme.default', 'light') }}';
        try { t = localStorage.getItem('banq.theme') || t; } catch (e) {}
        document.documentElement.dataset.theme = t;
        document.documentElement.classList.add('js'); // A511 · блоки прячутся до появления только при живом JS
        setTimeout(function () { if (!window.__banq) document.documentElement.classList.remove('js'); }, 4000); // скрипт не загрузился — показать всё
        // A512 · цвет панели браузера — по выбранной теме сайта, а не по теме системы
        document.querySelectorAll('meta[name=theme-color]').forEach(function (m) { m.content = t === 'dark' ? '#09090b' : '#efeff1'; });
        var n = 'full'; // A57 · вид меню до отрисовки — без прыжка сетки
        try { n = localStorage.getItem('banq.nav') || n; } catch (e) {}
        document.documentElement.dataset.nav = /^(full|icons|hidden)$/.test(n) ? n : 'full';
    })();
</script>
{{-- A552 · основной шрифт — сразу, не дожидаясь разбора стилей: текст не перерисовывается системным шрифтом --}}
@foreach (['cyrillic', 'latin'] as $sub)
    @php($font = rescue(fn () => Vite::asset("node_modules/@fontsource-variable/onest/files/onest-{$sub}-wght-normal.woff2"), null, false))
    @if ($font)<link rel="preload" href="{{ $font }}" as="font" type="font/woff2" crossorigin>@endif
@endforeach
@vite(['resources/css/app.css', 'resources/js/app.js'])
{{-- A601 · вход окном поверх страницы: sso.js TSOY ID ловит щелчок по любой ссылке на /sso/login. Вошедшему не нужен: привязка и подтверждение в кабинете идут страницей --}}
@if (\App\Support\Sso\SsoConfig::ready() && auth()->guest())
<script src="{{ \App\Support\Sso\SsoConfig::issuer() }}/assets/js/sso.js" data-client-id="{{ \App\Support\Sso\SsoConfig::clientId() }}" data-start-url="{{ route('sso.login', [], false) }}" data-links="{{ route('sso.login', [], false) }}" data-display="popup" defer></script>
@endif
{{-- A480 · виджет группы TSOY: кнопка-облако проектов и плашки; один файл на все сайты группы --}}
<script src="{{ asset('group/tsoy-group.js') }}?v=1.5.3" data-config="{{ route('group.config') }}" data-local defer></script>{{-- A503: tsoy.in берёт настройку у себя --}}
