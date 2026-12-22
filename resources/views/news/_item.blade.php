{{-- A234 · Строка ленты «Новости рынка» по дням: время, знак источника, заголовок со ссылкой на оригинал, анонс, рубрика и банки. $n --}}
@php($host = preg_replace('/^www\./', '', (string) parse_url($n->url, PHP_URL_HOST)))
<li class="mn-item">
    <time class="mn-time tabular" datetime="{{ $n->published_at?->toIso8601String() }}">{{ $n->published_at?->format('H:i') }}</time>
    <div class="mn-body">
        <a href="{{ $n->goUrl() }}" target="_blank" rel="noopener nofollow" class="mn-link group">
            <span class="mn-title">@if ($n->is_pinned)<span class="mnews-pin">Важно</span> @endif{{ $n->title }}<span class="mnews-ext">@include('partials.icon', ['i' => 'external', 'c' => 'w-3 h-3'])</span></span>
            @if ($n->summary)<span class="mn-lead">{{ $n->summary }}</span>@endif
        </a>
        <div class="mn-meta">
            <span class="mn-src"><span class="mnews-mark !w-5 !h-5 !rounded-md !text-[0.62rem]" aria-hidden="true" style="--h: {{ crc32($host) % 360 }}">{{ mb_strtoupper(mb_substr($n->sourceName(), 0, 1)) }}</span>{{ $n->sourceName() }}</span>
            @if ($n->theme && isset(\App\Services\News\NewsTriage::THEMES[$n->theme]))
                <a href="{{ route('news.index', ['theme' => $n->theme]) }}" class="mn-theme" data-theme-key="{{ $n->theme }}">@include('partials.icon', ['i' => \App\Services\News\NewsTriage::THEME_ICONS[$n->theme] ?? 'trend', 'c' => 'w-3.5 h-3.5']){{ \App\Services\News\NewsTriage::THEMES[$n->theme] }}</a>
            @endif
            @foreach ($n->banks->take(3) as $b)
                <a href="{{ route('news.index', ['bank' => $b->slug]) }}" class="mn-bank"><span class="mn-dot" style="--c: {{ $b->brand_color ?? 'var(--brand-1)' }}"></span>{{ $b->displayName() }}</a>
            @endforeach
        </div>
    </div>
    @if ($n->image_url)
        <a href="{{ $n->goUrl() }}" target="_blank" rel="noopener nofollow" class="mn-thumb" tabindex="-1" aria-hidden="true"><img src="{{ local_img($n->image_url) }}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.parentElement.remove()"></a>
    @endif
</li>
