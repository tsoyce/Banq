{{-- A62 · Лента новостей: строки со временем («13 ч назад»), как у новостных порталов; первая — с картинкой. --}}
@php($posts = $d['posts'] ?? collect())
@if ($posts->isNotEmpty())
<section class="card w-card" data-reveal>
    @php($sec = $d['section'] ?? null){{-- A135 --}}
    @include('widgets._head', ['title' => $w['title'] ?: ($sec?->name ?? 'Новости'), 'icon' => $sec?->icon ?: 'news', 'href' => $sec ? $sec->url() : route('blog.index').(($s['kind'] ?? '') ? '?kind='.$s['kind'] : '')])
    <ol class="news-list {{ $narrow ? 'is-narrow' : '' }}">
        @foreach ($posts as $i => $p)
            <li>
                <a href="{{ $p->url() }}" class="news-row group {{ $i === 0 && ! $narrow ? 'is-lead' : '' }}">
                    @if ($i === 0 && ! $narrow)<span class="news-thumb">@include('blog._cover', ['post' => $p, 'c' => 'group-hover:scale-[1.04] transition duration-700', 'imgSizes' => '(min-width: 1024px) 240px, 90vw'])</span>@endif
                    <span class="min-w-0">
                        <span class="news-title">{{ $p->title }}</span>
                        <span class="news-meta"><time datetime="{{ $p->published_at?->toIso8601String() }}">{{ $p->published_at?->diffForHumans(short: false) }}</time> · {{ $p->category?->name ?? $p->kindLabel() }}</span>
                        @if ($i === 0 && ! $narrow && $p->lead)<span class="news-lead">{{ $p->lead }}</span>@endif
                    </span>
                </a>
            </li>
        @endforeach
    </ol>
</section>
@endif
