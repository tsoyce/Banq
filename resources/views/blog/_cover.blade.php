{{-- A37 · Обложка публикации: картинка или типографская заглушка (градиент рубрики + крупная буква). $post, $c — классы, $size — кегль заглушки.
     A568 · $imgSizes — ширина места в вёрстке для srcset (WebP-копии); не передан — как у обложки на всю колонку. --}}
@php $color = $post->category?->colorOrDefault() ?? '#7b5cff'; @endphp
@if ($post->coverUrl())
    <img src="{{ $post->coverUrl() }}" alt="{{ $post->cover_alt ?: '' }}" class="post-cover {{ $c ?? '' }}" {{ img_attrs($post->coverUrl(), is_string($imgSizes ?? null) ? $imgSizes : '(min-width: 1024px) 800px, 100vw') }} loading="{{ ($eager ?? false) ? 'eager' : 'lazy' }}" decoding="async">
@else
    <div class="post-cover post-cover-gen {{ $c ?? '' }}" style="--c: {{ $color }}" aria-hidden="true">
        <span class="post-cover-glyph">{{ mb_strtoupper(mb_substr(trim(preg_replace('/^[«"„]+/u', '', $post->title)), 0, 1)) }}</span>
        @if ($post->category?->icon)@include('partials.icon', ['i' => $post->category->icon, 'c' => 'post-cover-icon'])@endif
    </div>
@endif
