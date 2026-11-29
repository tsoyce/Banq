{{-- A37 · Метка публикации (цветная точка + название) со ссылкой.
     A177 · Главная ось журнала — раздел: метка ведёт в раздел; старая рубрика WP — только если раздела нет. --}}
@if ($post->section?->is_active)
    <a href="{{ $post->section->url() }}" class="post-cat {{ $c ?? '' }}" style="--c: {{ $post->section->colorOrDefault() }}">{{ $post->section->name }}</a>
@elseif ($post->category)
    <a href="{{ route('blog.category', $post->category) }}" class="post-cat {{ $c ?? '' }}" style="--c: {{ $post->category->colorOrDefault() }}">{{ $post->category->name }}</a>
@else
    <span class="post-cat {{ $c ?? '' }}" style="--c: var(--faint)">{{ $post->kindLabel() }}</span>
@endif
