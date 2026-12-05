{{-- A281 · Авторские рейтинги: все опубликованные, у каждого — топ-3. --}}
@use('App\Services\Ratings\AuthorSubjects')
@extends('layouts.app', ['title' => 'Авторские рейтинги', 'description' => 'Рейтинги автора TSOY.IN: свои критерии, баллы, плюсы и минусы.'])

@section('content')
<div class="space-y-6">
    <header class="px-1 pt-1 space-y-3" data-reveal>
        <nav class="text-sm muted flex items-center gap-2"><a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span><a href="{{ route('ratings') }}" class="hover:text-[var(--text)]">Рейтинги</a><span class="faint">/</span><span>Авторские</span></nav>
        <h1 class="font-display font-bold text-4xl sm:text-[2.75rem] leading-[1.05]">Авторские <span class="text-grad">рейтинги</span></h1>
    </header>
    @include('ratings.author._grid', ['ratings' => $ratings])
</div>
@endsection
