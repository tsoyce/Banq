{{-- A253 · Админка → Сайт → Недостающие картинки: чужие картинки в текстах и замена своим файлом. --}}
@extends('layouts.admin', ['title' => 'Недостающие картинки'])

@php
    $total = collect($rows)->sum(fn ($r) => count($r['images']));
    $failed = collect($rows)->sum(fn ($r) => collect($r['images'])->where('failed', true)->count());
@endphp

@section('content')
<div>
    <p class="kicker">Сайт</p>
    <h1 class="font-display font-bold text-3xl">Недостающие картинки</h1>
    <p class="muted mt-1 max-w-3xl">Картинки в текстах, которые лежат на чужих сайтах: OneDrive, Дзен, ВКонтакте. Загрузите файл, и он встанет на место ссылки. Остальной текст не меняется.</p>
    <p class="text-sm muted tabular mt-2">Статей {{ count($rows) }} · картинок {{ $total }}@if ($failed) · не скачались при переносе {{ $failed }}@endif</p>
</div>

@if (session('status'))<p class="mt-4 text-sm" style="color: var(--ok)">{{ session('status') }}</p>@endif
@if ($errors->any())<p class="error mt-4">{{ $errors->first() }}</p>@endif

@forelse ($rows as $row)
    @php $p = $row['post']; @endphp
    <section class="glass p-6 mt-5 space-y-4">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <a href="{{ $p->url() }}" target="_blank" class="font-display font-bold text-xl hover:underline">{{ $p->title }}</a>
            <a href="{{ route('admin.resource.edit', [$p->type === 'page' ? 'pages' : 'posts', $p->id]) }}" class="text-sm muted hover:underline">Открыть в редакторе</a>
        </div>
        <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($row['images'] as $img)
                <li id="img-{{ md5($img['src']) }}" class="rounded-2xl border border-[var(--line)] p-3 space-y-2 min-w-0">
                    <div class="aspect-video rounded-xl overflow-hidden bg-[var(--surface-2,rgba(127,127,127,.08))] grid place-items-center">
                        <img src="{{ $img['src'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="w-full h-full object-cover" onerror="this.replaceWith(Object.assign(document.createElement('span'),{className:'text-xs faint',textContent:'не открывается'}))">
                    </div>
                    <p class="text-xs font-mono faint truncate" title="{{ $img['src'] }}">{{ parse_url($img['src'], PHP_URL_HOST) }}@if ($img['failed']) · <span style="color: var(--warn)">не скачалась при переносе</span>@endif</p>
                    @if ($img['open'])<a href="{{ $img['open'] }}" target="_blank" rel="noopener nofollow noreferrer" class="text-xs underline underline-offset-4">Открыть оригинал</a>@endif
                    <form method="POST" action="{{ route('admin.broken-images.upload', $p->id) }}" enctype="multipart/form-data" class="flex flex-wrap gap-2 items-center">
                        @csrf
                        <input type="hidden" name="src" value="{{ $img['src'] }}">
                        <input type="file" name="file" accept="image/jpeg,image/png,image/webp,image/gif" required class="text-xs min-w-0 flex-1">
                        <button class="btn btn-brand !py-1.5 text-sm">Загрузить</button>
                    </form>
                    <form method="POST" action="{{ route('admin.broken-images.fetch', $p->id) }}">
                        @csrf
                        <input type="hidden" name="src" value="{{ $img['src'] }}">
                        <button class="btn btn-ghost !py-1 text-xs">Скачать сервером</button>
                    </form>
                </li>
            @endforeach
        </ul>
    </section>
@empty
    <section class="glass p-6 mt-6"><p class="muted">Все картинки в текстах лежат у нас.</p></section>
@endforelse
@endsection
