{{-- A133 · Вкладки разделов журнала: «Всё» + Новости, Обзоры, Аналитика… Иконка в цвете раздела, число публикаций.
     $sections — разделы с posts_count, $section — текущий (null — общая лента). --}}
@if ($sections->where('posts_count', '>', 0)->isNotEmpty())
<x-hscroll label="Разделы журнала" class="hscroll-end">
    <a href="{{ route('blog.index') }}" class="jtab {{ ! $section && ! ($category ?? null) && ! ($tag ?? null) ? 'is-active' : '' }}" style="--c: var(--brand-1)">
        <span class="jtab-icon">@include('partials.icon', ['i' => 'grid', 'c' => 'w-[18px] h-[18px]'])</span>
        <span class="jtab-text"><b>Всё</b><small class="tabular">{{ $total }}</small></span>
    </a>
    @foreach ($sections as $sec)
        @continue(! $sec->posts_count && $section?->id !== $sec->id)
        <a href="{{ $sec->url() }}" class="jtab {{ $section?->id === $sec->id ? 'is-active' : '' }}" style="--c: {{ $sec->colorOrDefault() }}" @if ($section?->id === $sec->id) aria-current="page" @endif>
            <span class="jtab-icon">@include('partials.icon', ['i' => $sec->icon ?: 'news', 'c' => 'w-[18px] h-[18px]'])</span>
            <span class="jtab-text"><b>{{ $sec->name }}</b><small class="tabular">{{ $sec->posts_count }}</small></span>
        </a>
    @endforeach
</x-hscroll>
@endif
