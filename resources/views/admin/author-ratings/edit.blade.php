{{-- A303 · Настройки авторского рейтинга: название, вид предмета, страна, шкала, критерии с весами, тексты, публикация. --}}
@extends('layouts.admin', ['title' => $rating->exists ? 'Настройки · '.$rating->title : 'Новый рейтинг', 'crumbTail' => $rating->exists ? $rating->title : 'Новый рейтинг'])
@php
    use App\Models\AuthorRating;
    use App\Services\Ratings\AuthorSubjects;
    $criteria = old('criteria', $rating->criteria ?: [['key' => '', 'label' => '', 'weight' => 1, 'hint' => '']]);
    $locked = $rating->exists && $rating->entries()->exists();
@endphp

@section('content')
<header class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="font-display font-bold text-3xl">{{ $rating->exists ? $rating->title : 'Новый рейтинг' }}</h1>
        @if ($rating->exists)
            <nav class="seg mt-3" aria-label="Разделы рейтинга">
                <a href="{{ route('admin.author-ratings.scores', $rating) }}" class="muted">Оценки</a>
                <a href="{{ route('admin.author-ratings.edit', $rating) }}" class="is-active">Настройки</a>
            </nav>
        @endif
    </div>
    @if ($rating->exists)<a href="{{ route('ratings.author.show', $rating) }}" target="_blank" class="btn btn-ghost">На сайте @include('partials.icon', ['i' => 'external', 'c' => 'w-4 h-4'])</a>@endif
</header>

<form method="POST" action="{{ $rating->exists ? route('admin.author-ratings.update', $rating) : route('admin.author-ratings.store') }}" class="grid xl:grid-cols-[minmax(0,1.4fr)_minmax(20rem,1fr)] gap-6 items-start"
      x-data="{ criteria: @js(array_values($criteria)) }">
    @csrf @if ($rating->exists) @method('PUT') @endif
    <div class="space-y-6 min-w-0">
        <section class="card p-6 space-y-4">
            <label class="field"><span>Название</span><input name="title" class="input" required maxlength="160" value="{{ old('title', $rating->title) }}" placeholder="Цифровизация банков"></label>
            <label class="field"><span>Подводка</span><textarea name="lead" class="input" rows="2" maxlength="1000" placeholder="Одна-две фразы под заголовком">{{ old('lead', $rating->lead) }}</textarea></label>
            <label class="field"><span>Как оценивал</span><textarea name="method" class="input" rows="5" maxlength="5000" placeholder="Когда, на чём, что проверял. Абзацы — пустой строкой.">{{ old('method', $rating->method) }}</textarea></label>
        </section>

        <section class="card p-6 space-y-4">
            <div class="flex items-end justify-between gap-3">
                <div>
                    <h2 class="font-display font-bold text-xl">Критерии</h2>
                    <p class="text-xs muted mt-0.5">Вес 1–10: итог — среднее баллов с весами. Пустой балл не считается.</p>
                </div>
                <button type="button" class="btn btn-ghost !py-2" @click="criteria.push({ key: '', label: '', weight: 1, hint: '' })" :disabled="criteria.length >= 20">@include('partials.icon', ['i' => 'plus', 'c' => 'w-4 h-4']) Критерий</button>
            </div>
            <div class="space-y-2">
                <template x-for="(c, i) in criteria" :key="i">
                    <div class="plate p-3 grid sm:grid-cols-[minmax(0,1fr)_5.5rem_minmax(0,1.2fr)_auto] gap-2 items-center">
                        <input type="hidden" :name="`criteria[${i}][key]`" :value="c.key">
                        <input class="input !py-2" :name="`criteria[${i}][label]`" x-model="c.label" placeholder="Мобильное приложение" maxlength="80" aria-label="Критерий">
                        <label class="flex items-center gap-1.5 text-xs muted">вес <input type="number" min="1" max="10" class="input !py-2 tabular" :name="`criteria[${i}][weight]`" x-model.number="c.weight" aria-label="Вес"></label>
                        <input class="input !py-2 text-sm" :name="`criteria[${i}][hint]`" x-model="c.hint" placeholder="что оцениваю" maxlength="200" aria-label="Пояснение">
                        <button type="button" class="btn btn-ghost !p-2" @click="criteria.splice(i, 1)" :disabled="criteria.length < 2" aria-label="Убрать критерий">@include('partials.icon', ['i' => 'x', 'c' => 'w-4 h-4'])</button>
                    </div>
                </template>
            </div>
            <p class="text-xs muted">Переименование критерия баллы не сбрасывает. Убранный критерий уходит из итога.</p>
        </section>
    </div>

    <aside class="space-y-6 min-w-0">
        <section class="card p-6 space-y-4">
            <label class="field"><span>Что оцениваем</span>
                <select name="subject" class="input" @disabled($locked)>
                    @foreach (AuthorSubjects::options() as $k => $label)<option value="{{ $k }}" @selected(old('subject', $rating->subject) === $k)>{{ $label }}</option>@endforeach
                </select>
                @if ($locked)<input type="hidden" name="subject" value="{{ $rating->subject }}"><span class="text-xs muted">Оценки уже есть — вид не меняется.</span>@endif
            </label>
            <label class="field"><span>Страна</span>
                <select name="country_id" class="input">
                    <option value="">Все страны</option>
                    @foreach ($countries as $co)<option value="{{ $co->id }}" @selected((string) old('country_id', $rating->country_id) === (string) $co->id)>{{ $co->flag }} {{ $co->name }}</option>@endforeach
                </select>
            </label>
            <label class="field"><span>Шкала</span>
                <select name="scale" class="input">
                    @foreach (AuthorRating::SCALES as $k => $label)<option value="{{ $k }}" @selected((int) old('scale', $rating->scale) === $k)>{{ $label }}</option>@endforeach
                </select>
            </label>
            <label class="field"><span>Адрес</span><input name="slug" class="input font-mono text-sm" maxlength="120" value="{{ old('slug', $rating->slug) }}" placeholder="пусто — из названия"></label>
        </section>
        <section class="card p-6 space-y-4">
            <label class="field"><span>Статус</span>
                <select name="status" class="input">
                    @foreach (AuthorRating::STATUSES as $k => $label)<option value="{{ $k }}" @selected(old('status', $rating->status) === $k)>{{ $label }}</option>@endforeach
                </select>
            </label>
            <label class="switch"><span>Главный — первым в списке</span><input type="hidden" name="is_featured" value="0"><input type="checkbox" name="is_featured" value="1" class="sr-only" @checked(old('is_featured', $rating->is_featured))><i></i></label>
            <label class="field"><span>Порядок</span><input name="sort" type="number" min="0" class="input tabular" value="{{ old('sort', $rating->sort) }}"></label>
            @if ($rating->published_at)<p class="text-xs muted">Опубликован {{ $rating->published_at->format('d.m.Y') }}</p>@endif
        </section>
    </aside>

    @if ($errors->any())<ul class="error xl:col-span-2">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <div class="xl:col-span-2 flex flex-wrap gap-3">
        <a href="{{ route('admin.author-ratings.index') }}" class="btn btn-ghost">Назад</a>
        <button class="btn btn-primary">{{ $rating->exists ? 'Сохранить' : 'Создать и оценить' }}</button>
    </div>
</form>

@if ($rating->exists)
    <form method="POST" action="{{ route('admin.author-ratings.destroy', $rating) }}" onsubmit="return confirm('Удалить рейтинг со всеми оценками?')">
        @csrf @method('DELETE')
        <button class="btn btn-ghost text-[var(--bad)]">Удалить рейтинг</button>
    </form>
@endif
@endsection
