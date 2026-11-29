{{-- A90 · Свежие отзывы народного рейтинга: предмет, звёзды, заголовок, начало текста. Пусто — приглашение оценить. --}}
@php($list = $d['reviews'] ?? collect())
<section class="card w-card" data-reveal>
    @include('widgets._head', ['title' => $w['title'] ?: 'Свежие отзывы', 'icon' => 'quote', 'href' => route('reviews.index'), 'more' => 'Все отзывы'])
    @if ($list->isNotEmpty())
        <div class="grid {{ $narrow ? '' : 'md:grid-cols-2 gap-x-8' }}">
            @foreach ($list as $r)
                <a href="{{ ($r->targetUrl() ?? route('reviews.index')).'#review-'.$r->id }}" class="block py-4 border-t border-[var(--line)] first:border-t-0 {{ $narrow ? '' : 'md:[&:nth-child(2)]:border-t-0' }} group">
                    <span class="flex items-center justify-between gap-3">
                        <span class="text-xs muted truncate">{{ $r->typeLabel() }} · {{ $r->targetTitle() }}</span>
                        @include('partials.stars', ['score' => $r->score, 'starSize' => 'w-3.5 h-3.5'])
                    </span>
                    <span class="block font-semibold mt-1.5 group-hover:underline">{{ $r->title }}</span>
                    <span class="block text-sm muted mt-1 line-clamp-2">{{ $r->body }}</span>
                    <span class="block text-xs faint mt-1.5">{{ $r->user->name }} · {{ $r->published_at?->translatedFormat('j F') }}</span>
                </a>
            @endforeach
        </div>
    @else
        <div class="plate p-5 text-sm text-center">
            <p class="font-semibold">Отзывов пока нет</p>
            <p class="muted mt-1">Расскажите о своём банке, вкладе или карте — ваш отзыв может стать первым.</p>
            <a href="{{ route('banks.index') }}" class="btn btn-ghost mt-3 !py-2">Выбрать банк</a>
        </div>
    @endif
</section>
