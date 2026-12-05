{{-- A282 · «В авторских рейтингах» на странице предмета: место, итог, рейтинг. $places — AuthorPlaces::for(); или $about — модель. --}}
@php($places ??= app(\App\Services\Ratings\AuthorPlaces::class)->for($about))
@if ($places->isNotEmpty())
<section class="card p-5 sm:p-6 {{ $class ?? '' }}" data-reveal>
    <h2 class="font-display font-bold text-xl flex items-center gap-2 mb-2">@include('partials.icon', ['i' => 'crown', 'c' => 'w-5 h-5 text-[var(--brand-1)]']) В авторских рейтингах</h2>
    @foreach ($places as $p)
        <a href="{{ $p['rating']->url() }}#table" class="list-row group">
            <span class="author-place {{ $p['entry']->place <= 3 ? 'is-top' : '' }}">{{ $p['entry']->place }}</span>
            <span class="flex-1 min-w-0">
                <span class="block font-semibold truncate group-hover:underline underline-offset-4">{{ $p['rating']->title }}</span>
                <span class="block text-xs muted">{{ $p['entry']->place }} место из {{ $p['of'] }}</span>
            </span>
            <b class="tabular text-lg">{{ $p['rating']->fmt($p['entry']->total) }}<span class="text-xs muted font-normal"> / {{ $p['rating']->scale }}</span></b>
        </a>
    @endforeach
</section>
@endif
