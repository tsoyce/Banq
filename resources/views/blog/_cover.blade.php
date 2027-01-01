{{-- A37 · Обложка публикации: картинка, а без неё — рисунок. $post, $c — классы.
     A568 · $imgSizes — ширина места в вёрстке для srcset (WebP-копии); не передан — как у обложки на всю колонку.
     A615 · без картинки — ровный цвет рубрики и предмет по теме, собранный из линий знака (App\Support\LineArt, resources/js/lines.js);
     раньше был градиент с первой буквой. $lineStep — шаг полос (по умолчанию для карточки). --}}
@php $color = ($post->section?->is_active ? $post->section->colorOrDefault() : null) ?? $post->category?->colorOrDefault() ?? '#7b5cff'; @endphp
@if ($post->coverUrl())
    <img src="{{ $post->coverUrl() }}" alt="{{ $post->cover_alt ?: '' }}" class="post-cover {{ $c ?? '' }}" {{ img_attrs($post->coverUrl(), is_string($imgSizes ?? null) ? $imgSizes : '(min-width: 1024px) 800px, 100vw') }} loading="{{ ($eager ?? false) ? 'eager' : 'lazy' }}" decoding="async">
@else
    <span class="post-cover post-cover-gen {{ $c ?? '' }}" style="--c: {{ $color }}" aria-hidden="true"><canvas data-lines="{{ \App\Support\LineArt::forPost($post) }}" data-s="{{ $lineStep ?? 8 }}"></canvas></span>
@endif
