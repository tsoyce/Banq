{{-- A567 · Сайт → Картинки: WebP-копии своих картинок — сводка, «Обработать сейчас», настройки, откат к оригиналам --}}
@extends('layouts.admin', ['title' => 'Картинки'])

@php($mb = fn (int $b) => number_format($b / 1048576, 1, ',', ' ').' МБ')
@php($saved = $stats['original_bytes'] > 0 ? (int) round(100 - 100 * $stats['full_bytes'] / $stats['original_bytes']) : 0)

@section('content')
<div class="flex flex-wrap items-end gap-3">
    <div>
        <p class="kicker">Сайт</p>
        <h1 class="font-display font-bold text-3xl">Картинки</h1>
        <p class="muted mt-1">WebP-копии фото и обложек: каждые 5 минут, оригиналы не меняются.</p>
    </div>
    <span class="chip ml-auto"><span class="status-dot {{ $enabled && $webp ? 'status-approved' : 'status-pending' }}"></span> {{ ! $webp ? 'PHP без WebP' : ($enabled ? 'включено' : 'выключено') }}</span>
</div>
@error('run')<p class="error mt-4">{{ $message }}</p>@enderror

<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mt-6">
    <div class="plate p-4"><p class="muted text-xs">Готово</p><p class="font-display font-semibold text-2xl mt-1 tabular">{{ $stats['ready'] }} <span class="text-base muted">из {{ $stats['total'] }}</span></p></div>
    <div class="plate p-4"><p class="muted text-xs">В очереди</p><p class="font-display font-semibold text-2xl mt-1 tabular">{{ $stats['pending'] }}</p></div>
    <div class="plate p-4"><p class="muted text-xs">Легче на тех же адресах</p><p class="font-display font-semibold text-2xl mt-1 tabular">{{ $saved }}%</p>
        <p class="text-xs muted mt-0.5 tabular">{{ $mb($stats['original_bytes']) }} → {{ $mb($stats['full_bytes']) }}</p></div>
    <div class="plate p-4"><p class="muted text-xs">Копии на диске</p><p class="font-display font-semibold text-2xl mt-1 tabular">{{ $mb($stats['variants_bytes']) }}</p></div>
</div>

<div class="grid xl:grid-cols-[1fr_380px] gap-4 mt-4">
    <form method="POST" action="{{ route('admin.images.update') }}" class="card p-6 grid gap-4">
        @csrf @method('PUT')
        <h2 class="font-display font-bold text-lg">Настройки</h2>
        <label class="switch"><span>Делать WebP-копии<span class="block text-xs muted font-normal">Выключено — новые копии не делаются, готовые работают, пока их не удалить</span></span>
            <input type="hidden" name="webp" value="0"><input type="checkbox" name="webp" value="1" class="sr-only" @checked(old('webp', $enabled))><i></i></label>
        <label class="field max-w-48"><span>Качество, 60–90</span><input name="quality" type="number" min="60" max="90" class="input tabular" value="{{ old('quality', $quality) }}"></label>
        @error('quality')<p class="error">{{ $message }}</p>@enderror
        <p class="text-xs muted">Новое качество — все копии пересобираются заново за несколько проходов.</p>
        <div><button class="btn btn-primary">Сохранить</button></div>
    </form>

    <div class="card p-6 space-y-4">
        <h2 class="font-display font-bold text-lg">Действия</h2>
        <form method="POST" action="{{ route('admin.images.run') }}">@csrf
            <button class="btn btn-ghost w-full justify-center" @disabled(! $enabled || ! $webp)>@include('partials.icon', ['i' => 'refill', 'c' => 'w-4 h-4']) Обработать сейчас</button>
            <p class="text-xs muted mt-1">До 40 секунд, остальное доделает расписание.</p>
        </form>
        <form method="POST" action="{{ route('admin.images.purge') }}" onsubmit="return confirm('Удалить все WebP-копии? Сайт будет отдавать оригиналы, копии соберутся заново, если WebP включён.')">@csrf @method('DELETE')
            <button class="btn btn-ghost w-full justify-center">@include('partials.icon', ['i' => 'trash', 'c' => 'w-4 h-4']) Удалить копии</button>
        </form>
    </div>
</div>

@if ($stats['skips'])
    <details class="card p-6 mt-4">
        <summary class="cursor-pointer font-semibold">Пропущено · {{ count($stats['skips']) }}</summary>
        <div class="overflow-x-auto mt-3">
            <table class="table text-sm">
                <thead><tr><th>Файл</th><th>Причина</th></tr></thead>
                <tbody>
                @foreach ($stats['skips'] as $rel => $why)
                    <tr><td class="mono break-all"><a href="/{{ $rel }}" target="_blank" rel="noopener">{{ $rel }}</a></td><td class="muted">{{ $why }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </details>
@endif
@endsection
