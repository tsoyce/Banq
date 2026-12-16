{{-- A307 · Плюшки: бизнес-залы, страховки, fast track, консьерж — вкладки по видам, карточки программ с охватом в стране витрины. --}}
@use('App\Models\Perk')
@extends('layouts.app', [
    'title' => 'Плюшки банковских карт — бизнес-залы, страховки, fast track',
    'description' => 'Priority Pass, LoungeKey, DragonPass, страховки и другие привилегии: у каких карт и пакетов они есть.',
])

@section('content')
<div class="space-y-6">
    <header class="px-1 pt-1 space-y-3" data-reveal>
        <nav class="text-sm muted flex items-center gap-2"><a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span><span>Плюшки</span></nav>
        <h1 class="font-display font-bold text-4xl sm:text-[2.75rem] leading-[1.05]">Плюшки <span class="text-grad">карт и пакетов</span></h1>
    </header>

    @if ($total){{-- A516: без «Все 0» на пустом разделе --}}
    <nav class="seg overflow-x-auto max-w-full w-fit" aria-label="Виды плюшек" data-reveal>
        <a href="{{ route('perks.index') }}" class="{{ $kind ? 'muted' : 'is-active' }}">Все <span class="tabular opacity-60">{{ $total }}</span></a>
        @foreach (Perk::KINDS as $k => [$label])
            @if ($counts[$k] ?? 0)
                <a href="{{ route('perks.index', ['kind' => $k]) }}" class="{{ $kind === $k ? 'is-active' : 'muted' }}">{{ $label }} <span class="tabular opacity-60">{{ $counts[$k] }}</span></a>
            @endif
        @endforeach
    </nav>
    @endif

    @if ($perks->isEmpty())
        <div class="card p-10 text-center muted" data-reveal>Плюшки скоро появятся.</div>
    @else
        <section class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4 lg:gap-5">
            @foreach ($perks as $i => $p)
                <a href="{{ $p->url() }}" class="card lift perk-card p-6 flex flex-col gap-5" data-reveal style="--d: {{ min($i, 8) * 0.04 }}s">
                    <div class="flex items-start justify-between gap-3">
                        @include('perks._mark', ['perk' => $p, 'c' => 'is-lg'])
                        <span class="chip">@include('partials.icon', ['i' => $p->kindIcon(), 'c' => 'w-3.5 h-3.5']) {{ $p->kindLabel() }}</span>
                    </div>
                    <div class="min-w-0">
                        <h2 class="font-display font-bold text-2xl leading-tight">{{ $p->name }}</h2>
                        @if ($p->summary)<p class="muted text-sm mt-2 line-clamp-3">{{ $p->summary }}</p>@endif
                    </div>
                    <div class="mt-auto flex items-end justify-between gap-3">
                        @if ($p->reach)
                            <p><span class="font-display font-bold text-3xl tabular">{{ $p->reach }}</span> <span class="text-sm muted">{{ plural($p->reach, 'карта или пакет', 'карты и пакета', 'карт и пакетов') }}</span></p>
                        @else
                            <p class="text-sm muted">{{ $p->provider ?: ' ' }}</p>
                        @endif
                        @include('partials.icon', ['i' => 'arrow', 'c' => 'w-5 h-5 muted'])
                    </div>
                </a>
            @endforeach
        </section>
    @endif
</div>
@endsection
