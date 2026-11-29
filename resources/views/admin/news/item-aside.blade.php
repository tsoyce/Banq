{{-- A101 · Справа от новости: модерация в один клик, «в журнал», оригинал. --}}
<section class="card p-5 space-y-3">
    <h2 class="font-display font-bold text-lg">Модерация</h2>
    <p class="muted text-sm">{{ $item->sourceName() }} · {{ $item->published_at?->translatedFormat('j F Y, H:i') }} · сейчас: <b>{{ \App\Models\NewsItem::STATUSES[$item->status] }}</b>
        @if ($item->moderated_at)<span class="block faint text-xs">решение {{ $item->moderated_at->diffForHumans() }}</span>@endif</p>
    @if ($item->flags || $item->topic_score !== null){{-- A232 · почему на проверке --}}
        <div class="text-sm space-y-1">
            @if ($labels = $item->flagLabels())<p><b>Почему на проверке:</b> {{ implode(', ', $labels) }}</p>@endif
            @if ($item->topic_score !== null)<p class="faint text-xs">Очки темы «банки и финансы»: {{ $item->topic_score }} (по теме — от {{ config('banq.news.topic_publish') }})</p>@endif
        </div>
    @endif
    <div class="flex flex-wrap gap-2">
        @foreach (['published' => ['На сайт', 'btn-primary'], 'rejected' => ['Отклонить', 'btn-ghost']] as $st => [$label, $cls])
            @if ($item->status !== $st)
                <form method="POST" action="{{ route('admin.news.moderate', $item) }}">@csrf<input type="hidden" name="status" value="{{ $st }}"><button class="btn {{ $cls }} !py-2 text-sm">{{ $label }}</button></form>
            @endif
        @endforeach
        <form method="POST" action="{{ route('admin.news.draft', $item) }}">@csrf<button class="btn btn-ghost !py-2 text-sm">@include('partials.icon', ['i' => 'news', 'c' => 'w-4 h-4']) {{ $item->post_id ? 'Открыть черновик в журнале' : 'В журнал (черновик)' }}</button></form>
        <a href="{{ $item->url }}" target="_blank" rel="noopener nofollow" class="btn btn-ghost !py-2 text-sm">Оригинал @include('partials.icon', ['i' => 'external', 'c' => 'w-3 h-3'])</a>
    </div>
    @if ($item->image_url)<img src="{{ $item->image_url }}" alt="" class="rounded-xl max-h-48 object-cover" loading="lazy" referrerpolicy="no-referrer">@endif
    @if ($item->source?->terms_note)<p class="faint text-xs whitespace-pre-line">Условия сайта: {{ $item->source->terms_note }}</p>@endif
</section>
