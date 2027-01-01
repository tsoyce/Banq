{{--
    A18 · Модерация отзывов. A90 · Любой предмет (банк, вклад, карта, пакет, МПС): вкладки по статусу и «Жалобы»,
    фильтр по виду, «только с метками», поиск; карточка — предмет со ссылкой, автор и его история, метки ReviewFlags,
    жалобы читателей, оценки по критериям, плюсы/минусы; действия — опубликовать, отклонить (готовые причины), ответ банка,
    правка текста, снять жалобы, удалить; массовые действия по отмеченным. Страна — из плашки админки.
--}}
@php
    use App\Http\Controllers\Admin\ReviewController as RC;
    use App\Models\Review;
    use App\Services\Reviews\ReviewTargets;
    $link = fn (array $p) => route('admin.reviews.index', array_filter(array_merge(['status' => $status, 'type' => $type, 'flagged' => $flagged ? 1 : null, 'q' => $q ?: null], $p), fn ($v) => $v !== null && $v !== ''));
@endphp
@extends('layouts.admin', ['title' => 'Отзывы'])

@section('content')
<header class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="font-display font-bold text-3xl">Отзывы</h1>
        <p class="muted text-sm mt-1 max-w-2xl">Метки — подсказки автоматики, решение за вами.</p>
    </div>
    <nav class="seg">
        @foreach (RC::TABS as $key => $label)
            <a href="{{ $link(['status' => $key, 'type' => null]) }}" class="{{ $status === $key ? 'is-active' : 'muted' }}">{{ $label }} <span class="tabular opacity-60">{{ $counts[$key] ?? 0 }}</span></a>
        @endforeach
    </nav>
</header>

<form method="GET" action="{{ route('admin.reviews.index') }}" class="card p-4 flex flex-wrap items-center gap-3">
    <input type="hidden" name="status" value="{{ $status }}">
    <div class="flex flex-wrap gap-1.5">
        <a href="{{ $link(['type' => null]) }}" class="chip {{ $type ? '' : '!bg-[var(--ink)] !text-[var(--ink-text)]' }}">Все</a>
        @foreach (ReviewTargets::TYPES as $k => $t)
            @if ($typeCounts[$k] ?? 0)<a href="{{ $link(['type' => $k]) }}" class="chip {{ $type === $k ? '!bg-[var(--ink)] !text-[var(--ink-text)]' : '' }}">{{ $t['label'] }} <span class="tabular opacity-60">{{ $typeCounts[$k] }}</span></a>@endif
        @endforeach
    </div>
    @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
    <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="flagged" value="1" @checked($flagged) onchange="this.form.submit()"> Только с метками</label>
    <input type="search" name="q" value="{{ $q }}" class="input !py-2 flex-1 min-w-48" placeholder="Поиск по тексту, имени или почте автора">
    <button class="btn btn-ghost !py-2">@include('partials.icon', ['i' => 'search', 'c' => 'w-4 h-4']) Найти</button>
</form>

<div x-data="{ ids: [], all: @js($reviews->pluck('id')), toggleAll() { this.ids = this.ids.length === this.all.length ? [] : [...this.all] } }" class="space-y-4">
    @if ($reviews->isNotEmpty())
        <form method="POST" action="{{ route('admin.reviews.bulk') }}" class="card p-3 flex flex-wrap items-center gap-2 sticky top-2 z-20" x-data="{ act: '' }">
            @csrf
            <label class="flex items-center gap-2 text-sm font-semibold px-2"><input type="checkbox" @change="toggleAll()" :checked="ids.length && ids.length === all.length"> Отмечено: <span class="tabular" x-text="ids.length">0</span></label>
            <template x-for="id in ids" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <select name="action" x-model="act" class="input !py-2 !w-auto" :disabled="! ids.length" required>
                <option value="">Действие…</option>
                <option value="approve">Опубликовать</option>
                <option value="reject">Отклонить</option>
                <option value="delete">Удалить</option>
            </select>
            <select name="reject_reason" x-show="act === 'reject'" x-cloak class="input !py-2 flex-1 min-w-56" :required="act === 'reject'">
                @foreach (Review::REJECT_REASONS as $reason)<option>{{ $reason }}</option>@endforeach
            </select>
            <button class="btn btn-primary !py-2" :disabled="! ids.length || ! act">Применить</button>
        </form>
    @endif

    @forelse ($reviews as $r)
        @php
            $u = $r->user;
            $target = $r->reviewable;
            $url = $r->targetUrl();
        @endphp
        <article class="card p-6 space-y-4 rv-mod" :class="ids.includes({{ $r->id }}) && 'is-selected'" x-data="{ mode: null }">
            <header class="flex flex-wrap items-start gap-3 justify-between">
                <div class="flex items-start gap-3 min-w-0">
                    <input type="checkbox" class="mt-3" value="{{ $r->id }}" x-model.number="ids" aria-label="Отметить отзыв">
                    @if ($target)@include('reviews._mark', ['m' => $target, 'type' => $r->reviewable_type])@endif
                    <div class="min-w-0">
                        <p class="font-semibold"><span class="chip !py-0.5 mr-1">{{ $r->typeLabel() }}</span>
                            @if ($url)<a href="{{ $url }}#review-{{ $r->id }}" target="_blank" class="hover:underline">{{ $r->targetTitle() }}</a>@else{{ $r->targetTitle() }}@endif
                            @if ($r->country)<span class="muted font-normal text-sm">· {{ $r->country->name }}</span>@endif</p>
                        <p class="text-xs muted mt-1">
                            {{ $u->name }}@if (auth()->user()->isStaff()) · {{ $u->email }}@endif · {{ $r->updated_at->format('d.m.Y H:i') }}@if (auth()->user()->isStaff()) · IP {{ $r->ip ?? '—' }}@endif{{-- A621 · адрес и IP — только редакции --}}
                        </p>
                        <p class="text-xs muted mt-0.5">Автор: на сайте {{ $u->created_at?->diffForHumans(null, true) ?? '—' }}, отзывов {{ $u->reviews_count }}@if ($u->rejected_count), отклонено <b class="text-[var(--bad)]">{{ $u->rejected_count }}</b>@endif @if ($r->usageLabel())· клиент {{ $r->usageLabel() }}@endif</p>
                    </div>
                </div>
                <div class="text-right">
                    @include('partials.stars', ['score' => $r->score, 'starSize' => 'w-5 h-5'])
                    @if ($r->recommend !== null)<p class="mt-1"><span class="rv-badge {{ $r->recommend ? 'is-yes' : 'is-no' }}">{{ $r->recommend ? 'рекомендует' : 'не рекомендует' }}</span></p>@endif
                </div>
            </header>

            @if ($r->flags || $r->reports)
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($r->flagLabels() as $f)<span class="rv-flag {{ in_array($f, [\App\Services\Reviews\ReviewFlags::LABELS['profanity'], \App\Services\Reviews\ReviewFlags::LABELS['card_number'], \App\Services\Reviews\ReviewFlags::LABELS['duplicate']], true) ? 'is-bad' : '' }}">@include('partials.icon', ['i' => 'info', 'c' => 'w-3 h-3']) {{ $f }}</span>@endforeach
                </div>
            @endif

            <div x-show="mode !== 'edit'">
                <h2 class="font-semibold text-lg">{{ $r->title }} @if ($r->edited_by_moderator)<span class="text-xs faint font-normal">· поправлен модератором</span>@endif</h2>
                <p class="mt-1 whitespace-pre-line text-[15px]">{{ $r->body }}</p>
                @if ($r->pros || $r->cons)
                    <div class="rv-pc mt-3">
                        @if ($r->pros)<div><p class="rv-pc-h is-pro">Плюсы</p><p class="whitespace-pre-line text-sm">{{ $r->pros }}</p></div>@endif
                        @if ($r->cons)<div><p class="rv-pc-h is-con">Минусы</p><p class="whitespace-pre-line text-sm">{{ $r->cons }}</p></div>@endif
                    </div>
                @endif
                @if ($crit = $r->criteriaScores())
                    <ul class="rv-crit mt-3">@foreach ($crit as $label => $v)<li><span class="muted">{{ $label }}</span> <b class="tabular">{{ $v }}</b></li>@endforeach</ul>
                @endif
            </div>

            @if ($r->reporters->isNotEmpty())
                <div class="plate p-4 text-sm space-y-1.5">
                    <p class="font-semibold">Жалобы читателей · {{ $r->reporters->count() }}@if (! $r->reports)<span class="muted font-normal"> — сняты</span>@endif</p>
                    @foreach ($r->reporters as $rep)
                        <p><b>{{ Review::REPORT_REASONS[$rep->pivot->reason] ?? $rep->pivot->reason }}</b> <span class="muted">— {{ $rep->name }}, {{ \Illuminate\Support\Carbon::parse($rep->pivot->created_at)->format('d.m.Y') }}</span>@if ($rep->pivot->note): {{ $rep->pivot->note }}@endif</p>
                    @endforeach
                </div>
            @endif
            @if ($r->status === 'rejected' && $r->reject_reason)<p class="text-sm"><span class="chip !text-[var(--bad)]">отклонён</span> {{ $r->reject_reason }}</p>@endif
            @if ($r->reply)<div class="plate p-4 text-sm"><p class="font-semibold">{{ $r->reply_author ?: 'Ответ банка' }}</p><p class="whitespace-pre-line mt-1">{{ $r->reply }}</p></div>@endif

            <div class="flex flex-wrap gap-2">
                @if ($r->status !== 'approved')
                    <form method="POST" action="{{ route('admin.reviews.update', $r) }}">@csrf @method('PUT')<input type="hidden" name="action" value="approve"><button class="btn btn-primary !py-2">@include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4']) Опубликовать</button></form>
                @endif
                @if ($r->status !== 'rejected')<button type="button" class="btn btn-ghost !py-2" @click="mode = mode === 'reject' ? null : 'reject'">Отклонить…</button>@endif
                <button type="button" class="btn btn-ghost !py-2" @click="mode = mode === 'reply' ? null : 'reply'">Ответ банка…</button>
                <button type="button" class="btn btn-ghost !py-2" @click="mode = mode === 'edit' ? null : 'edit'">@include('partials.icon', ['i' => 'pen', 'c' => 'w-4 h-4']) Править</button>
                @if ($r->reports)
                    <form method="POST" action="{{ route('admin.reviews.update', $r) }}">@csrf @method('PUT')<input type="hidden" name="action" value="clear_reports"><button class="btn btn-ghost !py-2">Снять жалобы</button></form>
                @endif
                <form method="POST" action="{{ route('admin.reviews.destroy', $r) }}" class="ml-auto">@csrf @method('DELETE')<button class="btn btn-outline !py-2 text-[var(--bad)]">Удалить</button></form>
            </div>
            <form method="POST" action="{{ route('admin.reviews.update', $r) }}" x-show="mode === 'reject'" x-cloak class="plate p-4 space-y-3" x-data="{ reason: '' }">
                @csrf @method('PUT')<input type="hidden" name="action" value="reject">
                <div class="flex flex-wrap gap-1.5">
                    @foreach (Review::REJECT_REASONS as $reason)<button type="button" class="chip hover:!text-[var(--text)]" @click="reason = @js($reason)">{{ $reason }}</button>@endforeach
                </div>
                <div class="flex flex-col sm:flex-row gap-3">
                    <input name="reject_reason" x-model="reason" class="input !bg-[var(--card)] flex-1" placeholder="Причина — её увидит автор" required maxlength="255">
                    <button class="btn btn-primary">Отклонить</button>
                </div>
            </form>
            <form method="POST" action="{{ route('admin.reviews.update', $r) }}" x-show="mode === 'reply'" x-cloak class="plate p-4 space-y-3">
                @csrf @method('PUT')<input type="hidden" name="action" value="reply">
                <input name="reply_author" class="input !bg-[var(--card)]" placeholder="Подпись: «Служба заботы банка»" value="{{ $r->reply_author }}" maxlength="120">
                <textarea name="reply" class="input !bg-[var(--card)]" placeholder="Официальный ответ банка или редакции">{{ $r->reply }}</textarea>
                <button class="btn btn-primary">Сохранить ответ</button>
            </form>
            <form method="POST" action="{{ route('admin.reviews.update', $r) }}" x-show="mode === 'edit'" x-cloak class="plate p-4 space-y-3">
                @csrf @method('PUT')<input type="hidden" name="action" value="edit">
                <p class="text-xs muted">Правьте только опечатки, личные данные и грубость — смысл оставьте автору. На сайте появится пометка «поправлен модератором».</p>
                <input name="title" class="input !bg-[var(--card)]" value="{{ $r->title }}" maxlength="160" required>
                <textarea name="body" class="input !bg-[var(--card)] !min-h-[160px]" maxlength="5000" required>{{ $r->body }}</textarea>
                <div class="grid sm:grid-cols-2 gap-3">
                    <textarea name="pros" class="input !bg-[var(--card)]" maxlength="1000" placeholder="Плюсы">{{ $r->pros }}</textarea>
                    <textarea name="cons" class="input !bg-[var(--card)]" maxlength="1000" placeholder="Минусы">{{ $r->cons }}</textarea>
                </div>
                <button class="btn btn-primary">Сохранить правку</button>
            </form>
        </article>
    @empty
        <div class="card p-10 text-center muted">{{ $status === 'pending' ? 'Очередь пуста — все отзывы проверены.' : ($status === 'reported' ? 'Жалоб нет.' : 'Здесь пока пусто.') }}</div>
    @endforelse
</div>

@if ($errors->any())<ul class="error">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
{{ $reviews->links() }}
@endsection
