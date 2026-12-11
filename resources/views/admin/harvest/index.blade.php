{{-- A104 · Данные → Сбор данных: очередь пакетов от сборщиков, источники, загрузить свой пакет на проверку. --}}
@extends('layouts.admin', ['title' => 'Сбор данных'])

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="font-display font-bold text-3xl">Сбор данных</h1>
        <p class="muted mt-1 max-w-3xl">В каталог попадает только проверенное и применённое. Ставки не перезаписываются — новая закрывает старую.</p>
    </div>
    <div class="flex flex-wrap gap-2">
    @if ($status === 'pending' && ($counts['pending'] ?? 0) > 0)
        {{-- A349 · всё на проверке — одной кнопкой --}}
        <form method="POST" action="{{ route('admin.harvest.apply-all') }}" onsubmit="return confirm('Применить все сборы на проверке ({{ $counts['pending'] }})?')">
            @csrf
            <button class="btn btn-primary">@include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4']) Применить все · {{ $counts['pending'] }}</button>
        </form>
    @endif
    <a href="{{ route('admin.resource.index', 'harvest-sources') }}" class="btn btn-ghost">@include('partials.icon', ['i' => 'download', 'c' => 'w-4 h-4']) Источники · {{ $sources->count() }}</a>
    </div>
</div>
@error('harvest')<p class="error mt-4">{{ $message }}</p>@enderror

<nav class="seg mt-6 w-fit">
    @foreach (\App\Models\Harvest::STATUSES as $k => $label)
        <a href="{{ route('admin.harvest.index', ['status' => $k]) }}" class="{{ $status === $k ? 'is-active' : '' }}" @if ($status === $k) aria-current="page" @endif>{{ $label }} <span class="faint tabular">{{ $counts[$k] ?? 0 }}</span></a>
    @endforeach
</nav>

<section class="card overflow-hidden mt-4">
    <div class="overflow-x-auto">
        <table class="table text-sm">
            <thead><tr><th>Сбор</th><th>Источник</th><th class="!text-right">Новых</th><th class="!text-right">Изменится</th><th class="!text-right">Ошибок</th><th>Когда</th></tr></thead>
            <tbody>
            @forelse ($harvests as $h)
                @php($t = $h->report['totals'] ?? [])
                <tr>
                    <td><a href="{{ route('admin.harvest.show', $h) }}" class="font-semibold hover:underline underline-offset-4">{{ $h->title }}</a>
                        @if ($h->country)<span class="faint text-xs block">{{ $h->country->name }}</span>@endif</td>
                    <td class="muted">{{ $h->source?->name ?? 'загружен вручную' }}</td>
                    <td class="text-right tabular" style="color: var(--ok)">{{ $t['created'] ?? 0 }}</td>
                    <td class="text-right tabular" style="color: var(--brand-1)">{{ $t['updated'] ?? 0 }}</td>
                    <td class="text-right tabular {{ ($t['error'] ?? 0) ? 'text-[var(--bad)] font-semibold' : 'faint' }}">{{ $t['error'] ?? 0 }}</td>
                    <td class="whitespace-nowrap">{{ $h->created_at->diffForHumans() }}@if ($h->reviewer)<span class="faint text-xs block">{{ $h->reviewer->name }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted text-center py-10">{{ $status === 'pending' ? 'Очередь пуста — всё проверено.' : 'Пусто.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
{{ $harvests->links() }}

<div class="grid lg:grid-cols-2 gap-4 mt-6">
    <section class="card p-5 space-y-3">
        <h2 class="font-display font-bold text-lg">Собрать сейчас</h2>
        @forelse ($sources->where('is_active', true) as $s)
            <form method="POST" action="{{ route('admin.harvest.run', $s) }}" class="flex items-center gap-3">
                @csrf
                <span class="flex-1 min-w-0"><span class="font-semibold block truncate">{{ $s->name }}</span><span class="faint text-xs">{{ \App\Models\HarvestSource::KINDS[$s->kind] }} · {{ $s->last_run_at ? 'был '.$s->last_run_at->diffForHumans() : 'ещё не было' }}</span></span>
                <button class="btn btn-ghost !py-1.5 text-sm">@include('partials.icon', ['i' => 'refill', 'c' => 'w-4 h-4']) Собрать</button>
            </form>
        @empty
            <p class="muted text-sm">Источников нет. <a class="underline" href="{{ route('admin.resource.create', 'harvest-sources') }}">Добавить</a></p>
        @endforelse
    </section>
    <form method="POST" action="{{ route('admin.harvest.upload') }}" enctype="multipart/form-data" class="card p-5 space-y-3">
        @csrf
        <h2 class="font-display font-bold text-lg">Пакет на проверку</h2>
        <p class="muted text-sm">Файл в формате обмена (JSON, CSV, XLSX, YAML…) — например, собранный вручную или агентом. Встанет в очередь, ничего не запишется до «Применить».</p>
        <input type="file" name="file" required class="input">
        <div class="grid sm:grid-cols-2 gap-3">
            <input type="text" name="title" placeholder="Подпись: Карты Halyk, ноябрь" class="input">
            <input type="text" name="country" placeholder="Страна по умолчанию: KZ" maxlength="2" class="input uppercase">
        </div>
        <button class="btn btn-primary">@include('partials.icon', ['i' => 'upload', 'c' => 'w-4 h-4']) Поставить в очередь</button>
    </form>
</div>
@endsection
