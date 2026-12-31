{{-- A90 · Свежие отзывы народного рейтинга: предмет, звёзды, заголовок, начало текста. A606: пока отзывов нет — блока нет. --}}
@php($list = $d['reviews'] ?? collect())
@if ($list->isNotEmpty())
<section class="card w-card" data-reveal>
    @include('widgets._head', ['title' => $w['title'] ?: 'Свежие отзывы', 'icon' => 'quote', 'href' => route('reviews.index'), 'more' => 'Все отзывы'])
    <div class="grid {{ $narrow ? '' : 'md:grid-cols-2 gap-x-8' }}">
        @foreach ($list as $r)
            <a href="{{ ($r->targetUrl() ?? route('reviews.index')).'#review-'.$r->id }}" class="block py-4 border-t border-[var(--line)] first:border-t-0 {{ $narrow ? '' : 'md:[&:nth-child(2)]:border-t-0' }} group">
                <span class="flex items-center justify-between gap-3">
                    <span class="text-xs muted truncate">{{ $r->typeLabel() }} · {{ $r->targetTitle() }}</span>
                    @include('partials.stars', ['score' => $r->score, 'starSize' => 'w-3.5 h-3.5'])
                </span>
                <span class="block font-semibold mt-1.5 group-hover:underline">{{ $r->title }}</span>
                <span class="block text-sm muted mt-1 line-clamp-2">{{ $r->body }}</span>
                <span class="block text-xs faint mt-1.5">{{ $r->user->name }} · {{ day_format($r->published_at) }}</span>
            </a>
        @endforeach
    </div>
</section>
@endif
