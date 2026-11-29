{{-- A102 · Новости рынка из источников: заголовки, источник и время, ссылка на оригинал. Пусто — блока нет. --}}
@php($items = $d['items'] ?? collect())
@if ($items->isNotEmpty())
<section class="card w-card" data-reveal>
    @include('widgets._head', ['title' => $w['title'] ?: 'Новости рынка', 'icon' => 'trend', 'href' => route('news.index', array_filter(['type' => $s['category'] ?? null])), 'more' => 'Вся лента'])
    <ol class="news-list mnews-list {{ $narrow ? 'is-narrow' : '' }}">
        @foreach ($items as $i => $n)
            <li>@include('news._row', ['n' => $n, 'lead' => $i === 0 && ! $narrow, 'compact' => $narrow || ! ($s['summary'] ?? true)])</li>
        @endforeach
    </ol>
</section>
@endif
