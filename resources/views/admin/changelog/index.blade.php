{{-- A110 · Админка → Сайт → Версии: что стоит на сервере и все выпуски (changelog/*.md). --}}
@extends('layouts.admin', ['title' => 'Версии'])

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="font-display font-bold text-3xl">Версии</h1>
        <p class="muted mt-1">Каждое обновление сайта — новая версия с записью «что нового». Посетители видят её в подвале и на странице <a href="{{ route('changelog') }}" class="underline" target="_blank">/changelog</a>.</p>
    </div>
    <a href="{{ route('changelog') }}" target="_blank" class="btn btn-primary">@include('partials.icon', ['i' => 'external', 'c' => 'w-4 h-4']) Страница «Что нового»</a>
</div>

<section class="grid md:grid-cols-3 gap-4 mt-6">
    <div class="card card-ink p-6 flex flex-col justify-between gap-4">
        <p class="text-white/60 text-sm">Текущая версия</p>
        <p class="font-display font-bold text-6xl tabular leading-none">v{{ banq_version() }}</p>
        <p class="text-white/70 text-sm">{{ $current ? $current['date']->translatedFormat('j F Y').' · '.$current['title'] : 'журнал пуст' }}</p>
    </div>
    <div class="card p-6 space-y-2 text-sm">
        <h2 class="font-display font-bold text-lg mb-1">На сервере</h2>
        <p class="muted">Коммит:
            @if ($deployed['sha'])<a href="{{ $repo }}/commit/{{ $deployed['sha'] }}" target="_blank" rel="noopener" class="mono font-semibold text-[var(--text)] hover:underline">{{ $deployed['short'] }}</a>
            @else<b class="text-[var(--text)]">—</b> <span class="faint">(появится после следующей выкладки)</span>@endif
        </p>
        <p class="muted">Выложено: <b class="text-[var(--text)]">{{ $deployed['deployed_at'] ? $deployed['deployed_at']->timezone(config('app.timezone'))->translatedFormat('j F Y, H:i') : '—' }}</b></p>
        <p class="muted">PHP {{ PHP_VERSION }} · Laravel {{ app()->version() }} · БД {{ config('database.default') }}</p>
    </div>
    <div class="card p-6 space-y-2 text-sm">
        <h2 class="font-display font-bold text-lg mb-1">Как выходит новая версия</h2>
        <p class="muted">Каждый PR добавляет файл <code class="mono">changelog/&lt;номер PR&gt;.md</code> — короткий текст для посетителей: что нового, что стало удобнее, что исправлено. Без него проверка в GitHub не пропустит PR. После слияния в main сайт обновляется сам, номер версии растёт.</p>
    </div>
</section>

<section class="card mt-4 overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="text-left faint">
            <tr class="border-b border-[var(--line)]">
                <th class="px-5 py-3 font-medium">Версия</th>
                <th class="px-3 py-3 font-medium">Дата</th>
                <th class="px-3 py-3 font-medium">Что вышло</th>
                <th class="px-3 py-3 font-medium">Изменения</th>
                <th class="px-3 py-3 font-medium">Журнал</th>
                <th class="px-5 py-3 font-medium text-right">PR</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($releases as $r)
                <tr class="border-b border-[var(--line)] last:border-0 align-top">
                    <td class="px-5 py-3"><a href="{{ route('changelog') }}#{{ $r['anchor'] }}" target="_blank" class="font-display font-bold text-base tabular hover:underline">v{{ $r['version'] }}</a></td>
                    <td class="px-3 py-3 whitespace-nowrap muted">{{ $r['date']->translatedFormat('j M Y') }}</td>
                    <td class="px-3 py-3 min-w-[260px]"><b>{{ $r['title'] }}</b>@if ($r['summary'])<span class="block muted mt-0.5">{{ $r['summary'] }}</span>@endif</td>
                    <td class="px-3 py-3">
                        <div class="flex flex-wrap gap-1.5">
                            @foreach (\App\Support\Changelog::KINDS as [$k, $label])
                                @if (isset($r['kinds'][$k]))<span class="cl-kind is-{{ $k }} !normal-case !tracking-normal">{{ $label }} · {{ $r['kinds'][$k] }}</span>@endif
                            @endforeach
                        </div>
                    </td>
                    <td class="px-3 py-3 mono text-xs muted whitespace-nowrap">{{ $r['journal'] ?? '—' }}</td>
                    <td class="px-5 py-3 text-right whitespace-nowrap"><a href="{{ $repo }}/pull/{{ $r['number'] }}" target="_blank" rel="noopener" class="mono hover:underline">#{{ $r['number'] }}</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-5 py-10 text-center muted">Файлов в changelog/ пока нет.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
<p class="faint text-xs mt-3">Файлов выпусков: {{ $files }} · папка <code class="mono">changelog/</code> в репозитории.</p>
@endsection
