{{-- A62 · Рейтинг банков на фирменном фоне. A530 · живой баннер: вкладки видов рейтинга (только где есть оценки),
     слева — лидер крупно, справа — топ-5 на стекле со шкалами; наведение на строку выводит банк в центр,
     без наведения строки сменяются сами (Alpine ratingBanner; при «меньше движения» — не листается). --}}
@php
    use App\Enums\RatingKind;
    $boards = $d['boards'] ?? collect();
    $first = $boards->has($d['kind']->value) ? $d['kind']->value : $boards->keys()->first();
@endphp
<section id="ratings" class="card card-brand rating-banner {{ $narrow ? 'is-narrow' : '' }} scroll-mt-32" data-reveal
         x-data="ratingBanner(@js($first), @js($boards->map->count()))" @mouseenter="paused = true" @mouseleave="paused = false" @focusin="paused = true" @focusout="paused = false">
    <span class="orb-soft"></span>
    <div class="relative flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('ratings') }}" class="rb-title group">{{ $w['title'] ?: 'Рейтинг банков' }} <span class="rb-arrow">@include('partials.icon', ['i' => 'arrow', 'c' => 'w-5 h-5'])</span></a>
        @if ($boards->count() > 1)
            <div class="rb-tabs" :class="{ 'is-live': true }" role="tablist" aria-label="Вид рейтинга">
                @foreach ($boards as $k => $list)
                    <button type="button" role="tab" :aria-selected="kind === '{{ $k }}'" :class="kind === '{{ $k }}' && 'is-on'" @click="pick('{{ $k }}')"
                            @if ($k === $first) aria-selected="true" data-first @endif>@include('partials.icon', ['i' => RatingKind::from($k)->icon(), 'c' => 'w-3.5 h-3.5']) {{ RatingKind::from($k)->label() }}@if ($k === RatingKind::People->value && $d['reviews']) <span class="opacity-60 tabular">{{ $d['reviews'] }}</span>@endif</button>
                @endforeach
            </div>
        @elseif ($first)
            <span class="chip !bg-white/15 !text-white">@include('partials.icon', ['i' => RatingKind::from($first)->icon(), 'c' => 'w-3.5 h-3.5']) {{ $first === RatingKind::People->value ? 'народный рейтинг · '.$d['reviews'].' '.plural($d['reviews'], 'отзыв', 'отзыва', 'отзывов') : mb_strtolower(RatingKind::from($first)->label()).' рейтинг' }}</span>
        @endif
    </div>

    @foreach ($boards as $k => $list)
        @php $kind = RatingKind::from($k); @endphp
        <div class="relative rating-banner-grid" data-kind="{{ $k }}" @if ($k !== $first) x-cloak @endif x-show="kind === '{{ $k }}'">
            @unless ($narrow)
                <div class="rb-spot" :class="{ 'is-live': true }">
                    @foreach ($list as $n => $sc)
                        @php $delta = $sc->delta($kind); @endphp
                        <a href="{{ route('banks.show', $sc->bank) }}" class="rb-leader" :class="i === {{ $n }} && 'is-on'" tabindex="-1">
                            <span class="flex items-center gap-3">
                                {{ $sc->bank->markHtml('!w-11 !h-11 !text-[0.62rem] ring-2 ring-white/40') }}
                                <span class="min-w-0">
                                    <span class="block font-semibold text-lg truncate">{{ $sc->bank->displayName() }}</span>
                                    <span class="block text-sm text-white/70">{{ $n + 1 }} место · {{ mb_strtolower($kind->label()) }}</span>
                                </span>
                            </span>
                            <span class="rb-score tabular">{{ score_format($sc->score($kind)) }}<sup>/5</sup>
                                @if ($delta)<span class="rb-delta">{{ $delta > 0 ? '▲' : '▼' }} {{ number_format(abs($delta), 1, ',', '') }}</span>@endif
                            </span>
                        </a>
                    @endforeach
                </div>
            @endunless
            <ol class="rating-glass" :class="{ 'is-live': true }">
                @foreach ($list as $n => $sc)
                    @php $score = $sc->score($kind); @endphp
                    <li>
                        <a href="{{ route('banks.show', $sc->bank) }}" class="rb-row" :class="i === {{ $n }} && 'is-on'" @mouseenter="i = {{ $n }}" @focus="i = {{ $n }}">
                            <span class="text-sm font-bold opacity-70 w-4 tabular">{{ $n + 1 }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold truncate">{{ $sc->bank->displayName() }}</span>
                                <span class="rb-meter"><i style="width: {{ round(max(0, min(5, (float) $score)) / 5 * 100) }}%"></i></span>
                            </span>
                            <b class="tabular text-lg">{{ score_format($score) }}</b>
                        </a>
                    </li>
                @endforeach
            </ol>
        </div>
    @endforeach
</section>
