{{-- A57 · Группы меню (боковое меню и выезжающее). $groups — [['title' => ?string, 'items' => [Navigation::item…]]]
     A134 · у пункта с children (Журнал) — подменю разделов: раскрыто в журнале, иначе по стрелке; в виде «иконки» скрыто. --}}
<nav class="nav-list" aria-label="Разделы">
    @foreach ($groups as $g)
        <div class="nav-group">
            @if ($g['title'])<span class="nav-head">{{ $g['title'] }}</span>@endif
            @foreach ($g['items'] as $it)
                @if ($it['href'])
                    @php($kids = $it['children'] ?? [])
                    @if ($kids)
                        {{-- A160 · состояние подменю: внутри раздела — раскрыто, иначе как оставил посетитель (localStorage banq.nav.{key}) --}}
                        <div class="nav-tree" x-data="navTree(@js($it['key'] ?? 'tree'), {{ $it['active'] ? 'true' : 'false' }})" :class="{ 'is-open': open }" @class(['is-open' => $it['active']])>
                            <div class="nav-tree-row">
                                <a href="{{ $it['href'] }}" class="nav-link flex-1 {{ $it['active'] ? 'is-active' : '' }}" data-tip="{{ $it['label'] }}" @if ($it['color']) style="--c: {{ $it['color'] }}" @endif @if ($it['active'] && ! collect($kids)->contains('active', true)) aria-current="page" @endif>
                                    @include('partials.icon', ['i' => $it['icon']])<span class="nav-label">{{ $it['label'] }}</span>
                                </a>
                                <button type="button" class="nav-tree-btn" @click="toggle()" :aria-expanded="open" aria-expanded="{{ $it['active'] ? 'true' : 'false' }}" aria-label="Разделы: {{ $it['label'] }}">@include('partials.icon', ['i' => 'down', 'c' => 'w-4 h-4'])</button>
                            </div>
                            <div class="nav-sub" role="group" aria-label="{{ $it['label'] }}" :inert="!open" @if (! $it['active']) inert @endif>
                                {{-- A160 · единственная обёртка: grid 0fr→1fr сворачивает только одну строку, без неё пункты вылезали --}}
                                <div class="nav-sub-in">
                                @foreach ($kids as $k)
                                    <a href="{{ $k['href'] }}" class="nav-sub-link {{ $k['active'] ? 'is-active' : '' }}" style="--c: {{ $k['color'] ?: 'var(--brand-1)' }}" @if ($k['active']) aria-current="page" @endif><i aria-hidden="true"></i>{{ $k['label'] }}</a>
                                @endforeach
                                </div>
                            </div>
                        </div>
                    @else
                    <a href="{{ $it['href'] }}" class="nav-link {{ $it['active'] ? 'is-active' : '' }}" data-tip="{{ $it['label'] }}" @if ($it['color']) style="--c: {{ $it['color'] }}" @endif @if ($it['active']) aria-current="page" @endif>
                        @include('partials.icon', ['i' => $it['icon']])<span class="nav-label">{{ $it['label'] }}</span>
                    </a>
                    @endif
                @else
                    <span class="nav-link is-soon" data-tip="{{ $it['label'] }} — скоро">@include('partials.icon', ['i' => $it['icon']])<span class="nav-label">{{ $it['label'] }}</span><span class="nav-soon">скоро</span></span>
                @endif
            @endforeach
        </div>
    @endforeach
</nav>
