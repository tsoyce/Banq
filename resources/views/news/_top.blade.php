{{-- A234 · Карточка «Главного»: $n, $lead (крупная). Картинка источника — если есть, иначе градиент с значком рубрики. --}}
@php($T = \App\Services\News\NewsTriage::class)
@php($theme = $n->theme && isset($T::THEMES[$n->theme]) ? $n->theme : 'economy')
<a href="{{ $n->goUrl() }}" target="_blank" rel="noopener nofollow" class="mn-top-card group {{ $lead ? 'is-lead' : '' }}" data-theme-key="{{ $theme }}">
    <span class="mn-top-media">
        <span class="mn-top-art" aria-hidden="true">@include('partials.icon', ['i' => $T::THEME_ICONS[$theme] ?? 'trend', 'c' => $lead ? 'w-16 h-16' : 'w-8 h-8'])</span>
        @if ($n->image_url)<img src="{{ local_img($n->image_url) }}" alt="" loading="{{ $lead ? 'eager' : 'lazy' }}" referrerpolicy="no-referrer" onerror="this.remove()" class="group-hover:scale-[1.04] transition duration-700">@endif
        <span class="mn-top-tag">@include('partials.icon', ['i' => $T::THEME_ICONS[$theme] ?? 'trend', 'c' => 'w-3.5 h-3.5']){{ $T::THEMES[$theme] }}</span>
    </span>
    <span class="mn-top-text">
        <span class="mn-top-title">@if ($n->is_pinned)<span class="mnews-pin">Важно</span> @endif{{ $n->title }}</span>
        @if ($lead && $n->summary)<span class="mn-lead">{{ $n->summary }}</span>@endif
        <span class="mn-top-meta"><b>{{ $n->sourceName() }}</b> · <time datetime="{{ $n->published_at?->toIso8601String() }}">{{ $n->published_at?->diffForHumans() }}</time>@if ($n->banks->isNotEmpty()) · {{ $n->banks->take(2)->map->displayName()->implode(', ') }}@endif</span>
    </span>
</a>
