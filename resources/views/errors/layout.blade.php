{{-- A67 · Страницы ошибок со знаком TA. Сами по себе: без базы, Vite и настроек, чтобы показываться даже при 500 / 503. --}}
@php
    try { $site = settings('site.name') ?: 'TSOY.IN'; } catch (\Throwable) { $site = 'TSOY.IN'; }
@endphp
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>@yield('title') · {{ $site }}</title>
<link rel="icon" href="/images/brand/favicon.svg" type="image/svg+xml">
<link rel="icon" href="/favicon.ico" sizes="any">
{{-- A216 · без Google Fonts: страница ошибки не должна зависеть от чужих серверов; Onest, если уже в кеше, иначе системный --}}
<script>try { var t = localStorage.getItem('banq.theme'); if (t) document.documentElement.dataset.theme = t; } catch (e) {}</script>
<style>
    :root { --bg: #efeff1; --card: #fff; --text: #0a0a0b; --muted: #6b6b75; --line: #e4e4e8; color-scheme: light; }
    @media (prefers-color-scheme: dark) { :root:not([data-theme=light]) { --bg: #09090b; --card: #141417; --text: #f4f4f5; --muted: #9a9aa3; --line: #26262b; color-scheme: dark; } }
    :root[data-theme=dark] { --bg: #09090b; --card: #141417; --text: #f4f4f5; --muted: #9a9aa3; --line: #26262b; color-scheme: dark; }
    * { box-sizing: border-box; }
    body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px 16px; background: var(--bg); color: var(--text);
        font: 16px/1.5 Onest, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
    .err { position: relative; overflow: hidden; width: min(640px, 100%); padding: clamp(28px, 6vw, 56px); border-radius: 32px; background: var(--card); box-shadow: 0 30px 60px -40px rgb(0 0 0 / .35); }
    .err::before { content: ''; position: absolute; right: -20%; bottom: -60%; width: 70%; aspect-ratio: 1; border-radius: 50%;
        background: radial-gradient(circle, rgb(143 79 232 / .22), transparent 65%); pointer-events: none; }
    .mark { display: inline-flex; align-items: center; gap: 10px; padding: 10px 16px; border-radius: 999px; background: #0a0a0b; color: #fff; font-weight: 700; text-decoration: none; letter-spacing: -.01em; }
    .mark img { width: 29px; height: 17px; }
    .code { margin: 28px 0 0; font-size: clamp(72px, 18vw, 128px); line-height: .9; font-weight: 800; letter-spacing: -.05em;
        background: linear-gradient(100deg, #d45bb4, #c13ad1 35%, #8f4fe8 65%, #3f7fdc); -webkit-background-clip: text; background-clip: text; color: transparent; }
    h1 { margin: 16px 0 8px; font-size: clamp(24px, 4vw, 32px); line-height: 1.15; letter-spacing: -.02em; }
    p { margin: 0; color: var(--muted); max-width: 32rem; }
    .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 28px; position: relative; }
    .btn { display: inline-flex; align-items: center; height: 44px; padding: 0 20px; border-radius: 999px; font-weight: 600; text-decoration: none; color: var(--text); border: 1px solid var(--line); }
    .btn.primary { background: var(--text); color: var(--bg); border-color: transparent; }
    button.btn { font: inherit; font-weight: 600; cursor: pointer; background: transparent; }
    .btn[hidden] { display: none; }
    @stack('styles')
</style>
</head>
<body>
<main class="err">
    <a href="/" class="mark"><img src="/images/brand/ta.svg" alt="">{{ $site }}</a>
    <p class="code" aria-hidden="true">@yield('code')</p>
    <h1>@yield('title')</h1>
    <p>@yield('message')</p>
    <div class="actions">
        <a href="/" class="btn primary">На главную</a>
        @hasSection('extra')@yield('extra')@else<a href="/blog" class="btn">Журнал</a><a href="/banks" class="btn">Банки</a>@endif
    </div>
    @yield('after')
</main>
</body>
</html>
