{{-- A62 · Рейтинг банков на фирменном фоне: народный, а пока отзывов нет — объективный; топ-3 на стеклянной плашке. --}}
<a href="{{ route('ratings') }}" id="ratings" class="card card-brand lift rating-banner {{ $narrow ? 'is-narrow' : '' }} scroll-mt-32" data-reveal>
    <span class="orb-soft"></span>
    <span class="chip !bg-white/15 !text-white w-fit relative">@include('partials.icon', ['i' => 'star', 'c' => 'w-3.5 h-3.5']) {{ $d['kind'] === \App\Enums\RatingKind::People ? 'народный рейтинг · '.$d['reviews'].' '.plural($d['reviews'], 'отзыв', 'отзыва', 'отзывов') : 'объективный рейтинг' }}</span>
    <span class="relative rating-banner-grid">
        <span>
            <span class="block font-display font-bold text-3xl sm:text-5xl leading-[1.02] tracking-tight">{{ $w['title'] ?: 'Рейтинг банков' }}</span>
            <span class="block mt-3 text-white/75 max-w-md">Народный, объективный и авторский — рядом. Оцените свой банк — это две минуты.</span>
        </span>
        @if ($d['top']->isNotEmpty())
            <ol class="rating-glass">
                @foreach ($d['top'] as $n => $sc)
                    <li><span class="text-sm font-bold opacity-70 w-4">{{ $n + 1 }}</span><span class="font-semibold flex-1 truncate">{{ $sc->bank->displayName() }}</span><b class="tabular text-lg">{{ score_format($sc->score($d['kind'])) }}</b></li>
                @endforeach
            </ol>
        @endif
    </span>
</a>
