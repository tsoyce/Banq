{{-- A28 · Шапка личного кабинета; $user, $stats, $level — из AccountController::shell(), $tab — активная вкладка.
     A582: кабинет — это «моё» (отзывы с модерацией, избранное, сравнения, настройки), публичная карточка /u/… — «как видят другие».
     Шапка больше не повторяет публичную карточку: строка «кто я» и вкладки в одной карточке, крупные цифры — только на «Обзоре». --}}
<nav class="text-sm muted flex items-center gap-2 px-1 flex-wrap">
    <a href="{{ route('home') }}" class="hover:text-[var(--text)]">Главная</a><span class="faint">/</span>
    <span class="text-[var(--text)]">Личный кабинет</span>
</nav>

<section class="card p-2" data-reveal>
    <div class="flex items-center gap-4 px-3 pt-3 pb-4 sm:px-4">
        @include('partials.avatar', ['u' => $user, 'c' => 'avatar-md'])
        <div class="min-w-0 flex-1">
            <h1 class="font-display font-bold text-2xl sm:text-[28px] leading-tight truncate">{{ $user->name }}</h1>
            <p class="muted text-sm flex flex-wrap items-center gap-x-3 gap-y-1 mt-0.5">
                <span class="level !py-0.5"><i>@include('partials.icon', ['i' => 'award', 'c' => 'w-3 h-3'])</i>{{ $level['label'] }}</span>
                @unless ($user->is_public)<span class="inline-flex items-center gap-1">@include('partials.icon', ['i' => 'lock', 'c' => 'w-3.5 h-3.5']) профиль скрыт</span>@endunless
            </p>
        </div>
        {{-- Единственный вход в публичную карточку из кабинета --}}
        <a href="{{ route('profile.show', $user->username) }}" class="btn btn-ghost acct-eye shrink-0" title="Как видят другие" aria-label="Как видят другие">
            @include('partials.icon', ['i' => 'eye', 'c' => 'w-4 h-4'])<span class="lbl mono">{{ '@'.$user->username }}</span></a>
    </div>
    <nav class="tabs acct-tabs border-t border-[var(--line)] pt-2" aria-label="Разделы кабинета">
        @foreach ([
            ['index', 'grid', 'Обзор', null],
            ['reviews', 'pen', 'Отзывы', $stats['published'] + $stats['pending'] + $stats['rejected']],
            ['favorites', 'heart', 'Избранное', $stats['favorites']],
            ['comparisons', 'scale', 'Сравнения', $stats['comparisons']],
            ['settings', 'settings', 'Настройки', null],
        ] as [$key, $icon, $label, $count])
            <a href="{{ route('account.'.$key) }}" class="{{ $tab === $key ? 'is-active' : '' }}" title="{{ $label }}" aria-label="{{ $label }}" @if ($tab === $key) aria-current="page" @endif>
                @include('partials.icon', ['i' => $icon, 'c' => 'w-[18px] h-[18px]'])<span class="lbl">{{ $label }}</span>
                @if ($count)<span class="chip tabular {{ $tab === $key ? '!bg-white/15 !text-current' : '' }}">{{ $count }}</span>@endif
            </a>
        @endforeach
    </nav>
</section>
