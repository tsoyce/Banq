{{-- A62 · Темы: популярные теги журнала. --}}
@if (($d['tags'] ?? collect())->isNotEmpty())
<section class="card w-card" data-reveal>
    @include('widgets._head', ['title' => $w['title'] ?: 'Темы', 'icon' => 'tag'])
    <div class="flex flex-wrap gap-2">
        @foreach ($d['tags'] as $t)<a href="{{ route('blog.tag', $t) }}" class="btn btn-ghost !py-1.5 !px-3 text-sm !font-medium">#{{ $t->name }} <span class="faint text-xs">{{ $t->posts_count }}</span></a>@endforeach
    </div>
</section>
@endif
