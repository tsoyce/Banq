{{-- A102 · Строка новости рынка: метка источника, заголовок (ссылка на оригинал через счётчик), анонс, источник · время · банки. $n, $lead (bool), $compact (bool) --}}
@php($host = preg_replace('/^www\./', '', (string) parse_url($n->url, PHP_URL_HOST)))
<a href="{{ $n->goUrl() }}" target="_blank" rel="noopener nofollow" class="mnews-row group {{ ! empty($lead) ? 'is-lead' : '' }}">
    @if (! empty($lead) && $n->image_url)
        <span class="mnews-thumb"><img src="{{ local_img($n->image_url) }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="group-hover:scale-[1.04] transition duration-700" onerror="this.parentElement.remove()"></span>
    @else
        <span class="mnews-mark" aria-hidden="true" style="--h: {{ crc32($host) % 360 }}">{{ mb_strtoupper(mb_substr($n->sourceName(), 0, 1)) }}</span>
    @endif
    <span class="min-w-0">
        <span class="news-title">@if ($n->is_pinned)<span class="mnews-pin">Важно</span> @endif{{ $n->title }}<span class="mnews-ext">@include('partials.icon', ['i' => 'external', 'c' => 'w-3 h-3'])</span></span>
        <span class="news-meta"><b class="font-semibold">{{ $n->sourceName() }}</b> · <time datetime="{{ $n->published_at?->toIso8601String() }}">{{ $n->published_at?->diffForHumans() }}</time>@if (empty($compact) && $n->relationLoaded('banks') && $n->banks->isNotEmpty()) · {{ $n->banks->take(3)->map->displayName()->implode(', ') }}@endif</span>
        @if (empty($compact) && $n->summary)<span class="news-lead">{{ $n->summary }}</span>@endif
    </span>
</a>
