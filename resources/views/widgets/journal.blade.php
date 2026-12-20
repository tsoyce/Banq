{{-- A62 · Журнал сеткой: карточки публикаций с обложками (blog._card); в узкой колонке — списком с картинками. --}}
@php($posts = $d['posts'] ?? collect())
@if ($posts->isNotEmpty())
<section class="space-y-4" data-reveal>
    @php($cat = ($s['category'] ?? '') ? \App\Models\PostCategory::find($s['category']) : null)
    @php($sec = $d['section'] ?? null){{-- A135 · раздел журнала --}}
    @include('widgets._head', ['title' => $w['title'] ?: ($sec?->name ?? $cat?->name ?? 'Журнал'), 'icon' => $sec?->icon ?: 'layers', 'href' => $sec ? $sec->url().($cat ? '?c='.$cat->slug : '') : ($cat ? route('blog.category', $cat) : route('blog.index')), 'more' => 'Все'])
    @if ($narrow)
        <div class="card w-card space-y-1">
            @foreach ($posts as $p)
                <a href="{{ $p->url() }}" class="news-row group is-lead !grid-cols-[88px_minmax(0,1fr)]"><span class="news-thumb !aspect-[4/3]">@include('blog._cover', ['post' => $p, 'imgSizes' => '88px'])</span><span class="news-title">{{ $p->title }}</span></a>
            @endforeach
        </div>
    @else
        <div class="post-grid is-3">
            @foreach ($posts as $i => $p)@include('blog._card', ['post' => $p, 'i' => $i])@endforeach
        </div>
    @endif
</section>
@endif
