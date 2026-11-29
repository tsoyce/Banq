{{-- A62 · «Что можно у нас»: возможности сайта списком. --}}
<section class="card w-card" data-reveal>
    @include('widgets._head', ['title' => $w['title'] ?: 'Что можно у нас'])
    <div>
        @foreach ([['scale', 'Сравнить вклады, карты и банки', route('compare.index')], ['star', 'Оценить свой банк', route('ratings')], ['calc', 'Посчитать доход по вкладу', route('home').'#calc'], ['globe', 'Разобраться в уровнях карт', route('payment-systems.index')], ['shield', 'Проверить гарантию '.(country()?->guaranteeName() ?? 'вкладов'), route('banks.index')], ['news', 'Читать обзоры и аналитику', route('blog.index')]] as [$icon, $label, $href])
            <a href="{{ $href }}" class="list-row group">
                <span class="icon-tile group-hover:bg-[var(--ink)] group-hover:text-[var(--ink-text)] transition">@include('partials.icon', ['i' => $icon, 'c' => 'w-[19px] h-[19px]'])</span>
                <span class="font-medium">{{ $label }}</span>
            </a>
        @endforeach
    </div>
</section>
