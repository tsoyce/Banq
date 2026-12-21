{{-- A580 · Подпункты раздела меню админки: и в аккордеоне, и в подменю режима «только иконки». $items — из App\Admin\Navigation. --}}
@foreach ($items as $it)
    @if ($it['soon'])
        <span class="admin-link is-soon" aria-disabled="true"><span class="truncate">{{ $it['label'] }}</span><span class="ml-auto text-[10px] faint">скоро</span></span>
    @else
        <a href="{{ $it['url'] }}" class="admin-link {{ $it['active'] ? 'is-on' : '' }}" @if ($it['active']) aria-current="page" @endif>
            <span class="truncate">{{ $it['label'] }}</span>
            @if ($it['badge'])<span class="admin-badge ml-auto">{{ $it['badge'] }}</span>@endif
        </a>
    @endif
@endforeach
