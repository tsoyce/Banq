{{-- A04 · Общий <head>: мета, шрифты, тема до отрисовки (без мигания), Vite. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ isset($title) ? $title.' · ' : '' }}{{ settings('site.name') }}</title>
<meta name="description" content="{{ $description ?? settings('site.description') }}">
<meta property="og:title" content="{{ $title ?? settings('site.name') }}">
<meta property="og:description" content="{{ $description ?? settings('site.description') }}">
{{-- A67 · цвет панели браузера в обеих темах, манифест со знаком TA --}}
<meta name="theme-color" content="#efeff1" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#09090b" media="(prefers-color-scheme: dark)">
<link rel="manifest" href="{{ route('manifest') }}">
@if (settings('site.favicon'))
    <link rel="icon" href="{{ settings('site.favicon') }}">
@else
    {{-- A56 · знак TA --}}
    <link rel="icon" href="{{ asset('images/brand/favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('images/brand/favicon-32.png') }}" sizes="32x32" type="image/png">
@endif
<link rel="apple-touch-icon" href="{{ asset('images/brand/apple-touch-icon.png') }}">
<meta property="og:site_name" content="{{ settings('site.name') }}">
<meta property="og:locale" content="ru_RU">
@unless (View::hasSection('og-image')){{-- своя картинка у публикации/страницы: @section('og-image', '1') + мета в @push('head') --}}
    <meta property="og:image" content="{{ url(settings('site.og_image') ?: asset('images/brand/og.jpg')) }}"><meta name="twitter:card" content="summary_large_image">
@endunless
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Onest:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script>
    (function () {
        var t = '{{ settings('theme.default', 'light') }}';
        try { t = localStorage.getItem('banq.theme') || t; } catch (e) {}
        document.documentElement.dataset.theme = t;
        var n = 'full'; // A57 · вид меню до отрисовки — без прыжка сетки
        try { n = localStorage.getItem('banq.nav') || n; } catch (e) {}
        document.documentElement.dataset.nav = /^(full|icons|hidden)$/.test(n) ? n : 'full';
    })();
</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
