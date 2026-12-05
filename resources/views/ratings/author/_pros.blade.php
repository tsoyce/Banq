{{-- A281 · Плюсы и минусы строки рейтинга — раскрываются по щелчку. --}}
@if ($e->pros || $e->cons)
    <details class="author-pros mt-2">
        <summary class="text-sm font-semibold muted">Плюсы и минусы</summary>
        <div class="grid sm:grid-cols-2 gap-3 mt-2 text-sm">
            @if ($e->pros)<ul class="space-y-1">@foreach ($e->pros as $x)<li class="flex gap-2"><span class="text-[var(--ok)]">+</span>{{ $x }}</li>@endforeach</ul>@endif
            @if ($e->cons)<ul class="space-y-1">@foreach ($e->cons as $x)<li class="flex gap-2"><span class="text-[var(--bad)]">−</span>{{ $x }}</li>@endforeach</ul>@endif
        </div>
    </details>
@endif
