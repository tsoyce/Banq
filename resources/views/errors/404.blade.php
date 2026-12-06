@extends('errors.layout')
@section('code', '404')
@section('title', 'Страница не найдена')
@section('message', 'Адрес изменился или в ссылке опечатка.')
@section('extra')<button type="button" class="btn" data-play>Играть</button><a href="/blog" class="btn">Журнал</a>@endsection
{{-- A321 · Игра грузится только по «Играть»: до нажатия на странице нет ни canvas, ни скрипта. --}}
@php
    try { $gameV = filemtime(public_path('js/game404.js')); } catch (\Throwable) { $gameV = 0; }
@endphp
@push('styles')
    .game { position: relative; margin-top: 24px; }
    .g-hud { display: flex; justify-content: space-between; align-items: center; gap: 12px; font-size: 14px; color: var(--muted); font-variant-numeric: tabular-nums; }
    .g-hud b { color: var(--text); font-weight: 700; }
    .g-lives { display: inline-flex; gap: 6px; }
    .g-lives i { width: 18px; height: 12px; border-radius: 3px; background: var(--line); }
    .g-lives i.on { background: linear-gradient(100deg, #d45bb4, #8f4fe8 55%, #3f7fdc); }
    .g-stage { position: relative; height: clamp(320px, 56vh, 420px); margin-top: 12px; border-radius: 20px; border: 1px solid var(--line); overflow: hidden;
        background: linear-gradient(180deg, rgb(143 79 232 / .06), transparent 60%); touch-action: none; user-select: none; -webkit-user-select: none; }
    .g-stage canvas { display: block; outline: none; }
    .g-over { position: absolute; inset: 0; display: grid; place-content: center; justify-items: center; gap: 16px; text-align: center;
        background: color-mix(in srgb, var(--card) 72%, transparent); backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px); }
    .g-over[hidden] { display: none; }
    .g-over p { margin: 0; font-size: 20px; color: var(--text); }
    .g-help { margin-top: 12px; font-size: 13px; }
    .g-link { font: inherit; color: var(--text); background: none; border: 0; padding: 0; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; }
@endpush
@section('after')
<div class="game" data-game hidden></div>
<script>
(function () {
    var btn = document.querySelector('[data-play]');
    if (!btn) return;
    btn.addEventListener('click', function () {
        var D = window.DeviceOrientationEvent;
        if (D && typeof D.requestPermission === 'function') { try { D.requestPermission().catch(function () {}); } catch (e) {} }
        btn.hidden = true;
        var s = document.createElement('script');
        s.src = '/js/game404.js?v={{ $gameV }}';
        s.onerror = function () { btn.hidden = false; };
        document.body.appendChild(s);
        // повторное «Играть» после «Закрыть»: файл уже загружен — запускаем заново
        s.onload = function () { s.remove(); };
    });
    document.addEventListener('banq:game404-closed', function () { btn.hidden = false; btn.focus(); });
})();
</script>
@endsection
