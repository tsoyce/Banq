{{-- A90 · Народная оценка в шапке страницы предмета: звёзды, число отзывов, ссылка к ленте. $target, $light — на тёмном/цветном фоне. --}}
@php($s = app(\App\Services\Reviews\ReviewStats::class)->for($target))
<a href="#reviews" class="rv-pill {{ ($light ?? false) ? 'is-light' : '' }}">
    @if ($s)
        @include('partials.stars', ['score' => $s['avg'], 'starSize' => 'w-3.5 h-3.5'])
        <b class="tabular">{{ score_format($s['avg']) }}</b>
        <span class="opacity-70">{{ $s['count'] }} {{ plural($s['count'], 'отзыв', 'отзыва', 'отзывов') }}</span>
    @else
        @include('partials.icon', ['i' => 'star', 'c' => 'w-3.5 h-3.5'])
        <span>Оставить первый отзыв</span>
    @endif
</a>
