{{-- A61 · Заголовок виджета: иконка в плитке, название, ссылка «Все». $title, $icon, $href, $more --}}
<div class="w-head">
    <h2 class="w-title">
        @if (! empty($icon))<span class="w-icon">@include('partials.icon', ['i' => $icon, 'c' => 'w-[18px] h-[18px]'])</span>@endif
        @if (! empty($href))<a href="{{ $href }}" class="group inline-flex items-center gap-1">{{ $title }}<span class="w-arrow">@include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</span></a>@else{{ $title }}@endif
    </h2>
    @if (! empty($href) && ! empty($more))<a href="{{ $href }}" class="btn btn-ghost !py-1.5 !px-3 text-sm shrink-0 hidden sm:inline-flex">{{ $more }} @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>@endif
</div>
