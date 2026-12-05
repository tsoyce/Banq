{{-- A306 · «Плюшки» на странице карты, пакета, банка, платёжной системы: свои и через уровень/систему/карты (PerkFinder::forModel).
     $about — модель; $title — заголовок. Пусто — блока нет. --}}
@php($perkRows = app(\App\Services\Perks\PerkFinder::class)->forModel($about))
@if ($perkRows->isNotEmpty())
<section class="card p-5 sm:p-6 {{ $class ?? '' }}" id="perks" data-reveal>
    <div class="flex items-center justify-between gap-3 mb-2">
        <h2 class="font-display font-bold text-xl flex items-center gap-2">@include('partials.icon', ['i' => 'plane', 'c' => 'w-5 h-5 text-[var(--brand-1)]']) {{ $title ?? 'Плюшки' }}</h2>
        <a href="{{ route('perks.index') }}" class="text-sm muted hover:text-[var(--text)] shrink-0">Все плюшки →</a>
    </div>
    <div>
        @foreach ($perkRows as $x)
            <a href="{{ $x['perk']->url() }}" class="list-row group">
                @include('perks._mark', ['perk' => $x['perk']])
                <span class="flex-1 min-w-0">
                    <span class="block font-semibold truncate group-hover:underline underline-offset-4">{{ $x['perk']->name }}</span>
                    <span class="block text-xs muted truncate">{{ $x['perk']->kindLabel() }}@if ($x['terms']) · {{ $x['terms'] }}@endif @if ($x['via']) · {{ $x['via'] }}@endif</span>
                </span>
                @if ($x['unlimited'])<span class="chip !text-[0.7rem] shrink-0">∞</span>@endif
            </a>
        @endforeach
    </div>
</section>
@endif
