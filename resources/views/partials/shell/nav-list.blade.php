{{-- A57 · Группы меню (боковое меню и выезжающее). $groups — [['title' => ?string, 'items' => [Navigation::item…]]] --}}
<nav class="nav-list" aria-label="Разделы">
    @foreach ($groups as $g)
        <div class="nav-group">
            @if ($g['title'])<span class="nav-head">{{ $g['title'] }}</span>@endif
            @foreach ($g['items'] as $it)
                @if ($it['href'])
                    <a href="{{ $it['href'] }}" class="nav-link {{ $it['active'] ? 'is-active' : '' }}" data-tip="{{ $it['label'] }}" @if ($it['color']) style="--c: {{ $it['color'] }}" @endif @if ($it['active']) aria-current="page" @endif>
                        @include('partials.icon', ['i' => $it['icon']])<span class="nav-label">{{ $it['label'] }}</span>
                    </a>
                @else
                    <span class="nav-link is-soon" data-tip="{{ $it['label'] }} — скоро">@include('partials.icon', ['i' => $it['icon']])<span class="nav-label">{{ $it['label'] }}</span><span class="nav-soon">скоро</span></span>
                @endif
            @endforeach
        </div>
    @endforeach
</nav>
