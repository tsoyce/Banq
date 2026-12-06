{{-- A316 · Админка → Ставка и инфляция: по стране — источник, статус, ручной ввод, история. --}}
@extends('layouts.admin', ['title' => 'Ставка и инфляция'])

@section('content')
<div>
    <h1 class="font-display font-bold text-3xl">Ставка и инфляция</h1>
    <p class="muted mt-1">С сайта центробанка — дважды в день. Для стран без источника — вручную.</p>
</div>
@error('sync')<p class="error mt-4">{{ $message }}</p>@enderror

<div class="space-y-4 mt-6">
@foreach ($countries as $row)
    @php($c = $row['country'])
    @php($names = $labels($c))
    <section class="glass p-6 space-y-5">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="font-display font-bold text-xl flex items-center gap-2">{!! $c->flagImg('h-5') !!} {{ $c->name }}</h2>
            @if ($row['provider'])
                <a href="{{ $row['provider']->url('key_rate') }}" target="_blank" rel="noopener" class="chip">{{ $row['provider']->short() }} @include('partials.icon', ['i' => 'external', 'c' => 'w-3 h-3'])</a>
                @php($st = $row['status'])
                @if ($st)
                    <span class="text-xs" style="color: var({{ $st['ok'] ? '--ok' : '--bad' }})">{{ \Illuminate\Support\Carbon::parse($st['at'])->setTimezone($c->timezone ?: config('app.timezone'))->translatedFormat('j F, H:i') }} · {{ $st['ok'] ? 'успешно' : 'ошибка: '.$st['error'] }}</span>
                @endif
                <form method="POST" action="{{ route('admin.macro.sync', $c) }}" class="ml-auto">@csrf<button class="btn btn-ghost !py-1.5 text-sm">@include('partials.icon', ['i' => 'refill', 'c' => 'w-4 h-4']) Обновить сейчас</button></form>
            @else
                <span class="chip">Только вручную</span>
            @endif
        </div>

        <div class="grid sm:grid-cols-3 gap-3 text-sm">
            @foreach ($names as $k => $label)
                @php($i = $row['board']['items'][$k] ?? null)
                <div class="plate p-4">
                    <p class="muted text-xs">{{ $label }}</p>
                    <p class="font-display font-semibold text-2xl mt-1 tabular">{{ $i ? number_format($i['value'], 2, ',', ' ').'%' : '—' }}</p>
                    @if ($i)<p class="text-xs muted mt-0.5">@if ($i['monthly']){{ $i['date']->translatedFormat('F Y') }}@else с {{ $i['date']->translatedFormat('j F Y') }}@endif{{ $i['manual'] ? ' · вручную' : '' }}</p>@endif
                </div>
            @endforeach
        </div>

        <form method="POST" action="{{ route('admin.macro.store', $c) }}" class="flex flex-wrap items-end gap-2">
            @csrf
            <label class="text-sm space-y-1"><span class="muted text-xs block">Показатель</span>
                <select name="indicator" class="input !py-2">@foreach ($names as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
            <label class="text-sm space-y-1"><span class="muted text-xs block">Значение, %</span>
                <input name="value" inputmode="decimal" required class="input !py-2 w-28 tabular" placeholder="14,00"></label>
            <label class="text-sm space-y-1"><span class="muted text-xs block">С даты (инфляция — месяц)</span>
                <input name="date" type="date" required value="{{ now()->toDateString() }}" class="input !py-2"></label>
            <label class="text-sm space-y-1 flex-1 min-w-40"><span class="muted text-xs block">Заметка</span>
                <input name="note" class="input !py-2 w-full" maxlength="255"></label>
            <button class="btn btn-primary">Добавить</button>
        </form>

        @if ($row['history']->isNotEmpty())
            <details class="plate p-4">
                <summary class="cursor-pointer text-sm font-semibold">История · {{ $row['history']->count() }}</summary>
                <div class="overflow-x-auto mt-3">
                    <table class="table text-sm">
                        <thead><tr><th>Дата</th><th>Показатель</th><th class="!text-right">%</th><th>Источник</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($row['history'] as $r)
                            <tr>
                                <td class="tabular">{{ $r->monthly ? $r->date->translatedFormat('m.Y') : $r->date->format('d.m.Y') }}</td>
                                <td>{{ $names[$r->indicator] ?? $r->indicator }}@if ($r->note) <span class="muted">· {{ $r->note }}</span>@endif</td>
                                <td class="text-right tabular font-semibold">{{ number_format($r->value, 2, ',', ' ') }}</td>
                                <td class="muted">{{ $r->source === 'manual' ? 'вручную' : ($row['provider']?->short() ?? $r->source) }}</td>
                                <td class="text-right">
                                    <form method="POST" action="{{ route('admin.macro.destroy', $r) }}">@csrf @method('DELETE')<button class="btn btn-ghost !py-1 !px-2 text-xs" aria-label="Удалить">✕</button></form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    </section>
@endforeach
</div>
@endsection
