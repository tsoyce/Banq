{{-- A62 · «Актуальное»: самое читаемое — крупные номера 01…05. --}}
@php($posts = $d['posts'] ?? collect())
@if ($posts->isNotEmpty())
<section class="card w-card" data-reveal>
    @include('widgets._head', ['title' => $w['title'] ?: 'Актуальное', 'icon' => 'trend'])
    <ol class="trend-list {{ $narrow ? '' : 'is-wide' }}">
        @foreach ($posts as $i => $p)
            <li><a href="{{ $p->url() }}" class="trend-row group">
                <span class="trend-n">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                <span class="min-w-0"><span class="trend-title">{{ $p->title }}</span>
                    <span class="news-meta">@if ($p->publicViews())@include('partials.icon', ['i' => 'eye', 'c' => 'w-3.5 h-3.5 inline -mt-0.5']) {{ number_format($p->publicViews(), 0, ',', ' ') }} · @endif{{ ($p->section?->is_active ? $p->section->name : null) ?? $p->category?->name ?? $p->kindLabel() }}</span></span>
            </a></li>
        @endforeach
    </ol>
</section>
@endif
