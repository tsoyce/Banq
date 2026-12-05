{{-- A283 · Авторские рейтинги: список, новый рейтинг. --}}
@extends('layouts.admin', ['title' => 'Авторские рейтинги'])
@php use App\Services\Ratings\AuthorSubjects; @endphp

@section('content')
<header class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="font-display font-bold text-3xl">Авторские рейтинги</h1>
        <p class="muted text-sm mt-1">Свои критерии, веса и баллы. Итог и место считаются сами.</p>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('admin.ratings.index') }}" class="btn btn-ghost">Оценки банков</a>
        <a href="{{ route('admin.author-ratings.create') }}" class="btn btn-primary">@include('partials.icon', ['i' => 'plus', 'c' => 'w-4 h-4']) Новый рейтинг</a>
    </div>
</header>

<div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4">
    @forelse ($ratings as $r)
        <article class="card p-5 flex flex-col gap-4">
            <div class="flex items-start justify-between gap-3">
                <span class="icon-tile">@include('partials.icon', ['i' => AuthorSubjects::meta($r->subject)['icon']])</span>
                <span class="chip {{ $r->status === 'published' ? '' : 'opacity-70' }}">{{ \App\Models\AuthorRating::STATUSES[$r->status] ?? $r->status }}</span>
            </div>
            <div class="min-w-0">
                <a href="{{ route('admin.author-ratings.scores', $r) }}" class="font-display font-bold text-xl hover:underline">{{ $r->title }}</a>
                <p class="text-sm muted mt-1">{{ AuthorSubjects::meta($r->subject)['label'] }} · {{ $r->country ? $r->country->flag.' '.$r->country->name : 'все страны' }} · шкала {{ $r->scale }}</p>
            </div>
            <dl class="grid grid-cols-3 gap-2 text-sm">
                <div class="plate p-3"><dt class="muted text-xs">Критериев</dt><dd class="font-bold tabular text-lg">{{ count($r->criteriaList()) }}</dd></div>
                <div class="plate p-3"><dt class="muted text-xs">В рейтинге</dt><dd class="font-bold tabular text-lg">{{ $r->entries_count }}</dd></div>
                <div class="plate p-3"><dt class="muted text-xs">С итогом</dt><dd class="font-bold tabular text-lg">{{ $r->rated_count }}</dd></div>
            </dl>
            <div class="flex gap-2 mt-auto">
                <a href="{{ route('admin.author-ratings.scores', $r) }}" class="btn btn-primary !py-2 flex-1">Оценки</a>
                <a href="{{ route('admin.author-ratings.edit', $r) }}" class="btn btn-ghost !py-2">Настройки</a>
                <a href="{{ route('ratings.author.show', $r) }}" target="_blank" class="btn btn-ghost !py-2" title="На сайте">@include('partials.icon', ['i' => 'external', 'c' => 'w-4 h-4'])</a>
            </div>
        </article>
    @empty
        <p class="card p-8 text-center muted sm:col-span-2 xl:col-span-3">Рейтингов нет. <a href="{{ route('admin.author-ratings.create') }}" class="underline">Создать первый</a></p>
    @endforelse
</div>
@endsection
