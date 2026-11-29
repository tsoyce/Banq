{{-- A104 · Один сбор: счётчики, первоисточники, построчно «было → стало», применить / отклонить. --}}
@extends('layouts.admin', ['title' => $h->title, 'crumbTail' => $h->title])

@php($t = $h->report['totals'] ?? [])
@section('content')
<header class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="font-display font-bold text-3xl">{{ $h->title }}</h1>
        <p class="muted text-sm mt-1">{{ \App\Models\Harvest::STATUSES[$h->status] }} · собрано {{ $h->created_at->translatedFormat('j F Y, H:i') }}
            · {{ $h->source?->name ?? 'загружен вручную' }}@if ($h->reviewer) · решение: {{ $h->reviewer->name }}, {{ $h->reviewed_at?->diffForHumans() }}@endif
            @if ($h->import) · <a class="underline" href="{{ route('admin.exchange.show', $h->import) }}">запись в истории импорта</a>@endif</p>
    </div>
    <a href="{{ route('admin.harvest.index') }}" class="btn btn-ghost">К очереди</a>
</header>
@error('harvest')<p class="error">{{ $message }}</p>@enderror

<div class="grid grid-cols-2 md:grid-cols-5 gap-3">
    @foreach (['created' => ['Новых', 'var(--ok)'], 'updated' => ['Изменится', 'var(--brand-1)'], 'deleted' => ['Закроется', 'var(--bad)'], 'unchanged' => ['Без изменений', 'var(--muted)'], 'error' => ['Ошибок', 'var(--bad)']] as $k => [$l, $c])
        <div class="card p-4"><p class="label">{{ $l }}</p><p class="font-display font-bold text-3xl tabular mt-1" style="color: {{ ($t[$k] ?? 0) ? $c : 'var(--faint)' }}">{{ $t[$k] ?? 0 }}</p></div>
    @endforeach
</div>

@if ($h->source_urls || $h->note || $h->source?->terms_note)
    <section class="card p-5 text-sm space-y-2">
        @if ($h->source_urls)
            <p class="font-semibold">Первоисточники</p>
            <ul class="space-y-1">@foreach ($h->source_urls as $u)<li><a href="{{ $u }}" target="_blank" rel="noopener nofollow" class="underline underline-offset-4 break-all">{{ $u }}</a></li>@endforeach</ul>
        @endif
        @if ($h->note)<p class="muted whitespace-pre-line">{{ $h->note }}</p>@endif
        @if ($h->source?->terms_note)<p class="faint text-xs whitespace-pre-line">Условия сайта: {{ $h->source->terms_note }}</p>@endif
    </section>
@endif
@foreach ($h->report['warnings'] ?? [] as $w)<p class="text-sm text-[var(--warn)]">{{ $w }}</p>@endforeach

@if ($h->status === 'pending')
    <div class="card p-5 flex flex-wrap items-center gap-3 sticky top-4 z-10 shadow-lg">
        <p class="text-sm flex-1 min-w-60">Применить: <b>{{ $t['created'] ?? 0 }}</b> новых и <b>{{ $t['updated'] ?? 0 }}</b> изменений.@if ($t['error'] ?? 0) Строки с ошибками ({{ $t['error'] }}) будут пропущены.@endif
            <span class="faint block text-xs">Перед записью пакет проверяется ещё раз — если каталог успели поправить, применится актуальная разница.</span></p>
        <form method="POST" action="{{ route('admin.harvest.reject', $h) }}" class="flex gap-2">@csrf
            <input type="text" name="note" placeholder="Почему (необязательно)" class="input !py-2 text-sm w-48">
            <button class="btn btn-ghost">Отклонить</button></form>
        <form method="POST" action="{{ route('admin.harvest.apply', $h) }}">@csrf<button class="btn btn-primary">@include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4']) Применить</button></form>
    </div>
@endif

@include('admin.exchange._rows', ['rows' => $h->report['rows'] ?? [], 'entities' => $entities])
@endsection
