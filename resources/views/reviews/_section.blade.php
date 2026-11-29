{{--
    A90 · Лента отзывов на странице предмета (данные — ReviewFeed::page): народная оценка, сортировка, у банка — вкладки
    «Все / о банке / о вкладах / о картах…», отзывы, страницы. $kicker — номер и подпись секции.
--}}
@php
    use App\Services\Reviews\ReviewTargets;
    $base = ReviewTargets::url($reviewTarget);
    $q = fn (array $extra) => $base.(($p = http_build_query(array_filter(array_merge(['reviews' => request('reviews'), 'about' => $reviewAbout], $extra), fn ($v) => $v !== null && $v !== ''))) ? '?'.$p : '').'#reviews';
@endphp
<section id="reviews" class="card p-6 lg:p-7 scroll-mt-32" data-reveal>
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div>
            <p class="kicker">{!! $kicker ?? 'народный рейтинг' !!}</p>
            <h2 class="font-display font-bold text-[22px] mt-1">{{ $reviewType === 'bank' ? 'Отзывы клиентов' : 'Отзывы '.(ReviewTargets::TYPES[$reviewType]['about']) }}</h2>
        </div>
        @if ($reviews->total() > 1)
            <nav class="seg" aria-label="Сортировка отзывов">
                <a href="{{ $q(['reviews' => null]) }}" class="{{ request('reviews') !== 'helpful' ? 'is-active' : 'muted' }}">Новые</a>
                <a href="{{ $q(['reviews' => 'helpful']) }}" class="{{ request('reviews') === 'helpful' ? 'is-active' : 'muted' }}">Полезные</a>
            </nav>
        @endif
    </div>
    @if ($reviewStats)
        <div class="mt-5">@include('reviews._summary', ['s' => $reviewStats, 'type' => $reviewType])</div>
    @endif
    @if ($reviewKinds->count() > 1)
        <nav class="rv-kinds mt-4" aria-label="О чём отзывы">
            <a href="{{ $q(['about' => null]) }}" class="chip {{ $reviewAbout ? '' : 'is-active' }}">Все <span class="tabular opacity-60">{{ $reviewKinds->sum() }}</span></a>
            @foreach (ReviewTargets::TYPES as $k => $t)
                @if ($reviewKinds[$k] ?? 0)
                    <a href="{{ $q(['about' => $k]) }}" class="chip {{ $reviewAbout === $k ? 'is-active' : '' }}">{{ $k === 'bank' ? 'О банке' : $t['label'] }} <span class="tabular opacity-60">{{ $reviewKinds[$k] }}</span></a>
                @endif
            @endforeach
        </nav>
    @endif
    <div class="mt-2">
        @forelse ($reviews as $r)
            @include('reviews._item', ['r' => $r, 'onBank' => $reviewType === 'bank'])
        @empty
            <div class="text-center py-10">
                <span class="icon-tile mx-auto">@include('partials.icon', ['i' => 'star'])</span>
                <p class="font-semibold mt-3">Отзывов пока нет</p>
                <p class="text-sm muted mt-1">Расскажите о своём опыте — это поможет другим сделать выбор.</p>
                <a href="#review-form" class="btn btn-ghost mt-4">Написать первый отзыв</a>
            </div>
        @endforelse
    </div>
    @if ($reviews->hasPages())<div class="pt-4 border-t border-[var(--line)]">{{ $reviews->links() }}</div>@endif
</section>
