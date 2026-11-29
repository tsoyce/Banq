{{-- A101 · Справа от формы источника новостей: собрать сейчас, проверить без записи, последние новости. --}}
@php($latest = $source->items()->latest('published_at')->limit(8)->get())
<section class="card p-5 space-y-3">
    <h2 class="font-display font-bold text-lg">Сбор</h2>
    @error('news')<p class="error text-sm">{{ $message }}</p>@enderror
    <p class="muted text-sm">
        @if ($source->last_fetched_at)
            Последний раз {{ $source->last_fetched_at->diffForHumans() }}: {{ ['ok' => 'успешно, новых '.$source->last_new, 'not_modified' => 'лента не менялась', 'error' => 'ошибка', 'blocked' => 'сайт запретил обход в robots.txt'][$source->last_status] ?? $source->last_status }}.
            @if ($source->fails) Ошибок подряд: {{ $source->fails }} — следующий сбор реже. @endif
        @else
            Ещё не собирался. По расписанию — раз в {{ $source->interval_minutes }} мин.
        @endif
    </p>
    @if ($source->last_error)<p class="error text-xs">{{ $source->last_error }}</p>@endif
    <div class="flex flex-wrap gap-2">
        <form method="POST" action="{{ route('admin.news.run', $source) }}">@csrf<button class="btn btn-primary !py-2 text-sm">@include('partials.icon', ['i' => 'refill', 'c' => 'w-4 h-4']) Собрать сейчас</button></form>
        <form method="POST" action="{{ route('admin.news.preview', $source) }}">@csrf<button class="btn btn-ghost !py-2 text-sm">@include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4']) Проверить без записи</button></form>
        <a href="{{ route('admin.resource.index', ['news', 'source' => $source->id]) }}" class="btn btn-ghost !py-2 text-sm">Новости источника</a>
    </div>
</section>

@if ($preview = session('news_preview'))
    <section class="card p-5">
        <h2 class="font-display font-bold text-lg mb-2">Что нашлось <span class="faint tabular">{{ count($preview) }}</span></h2>
        <ol class="divide-y divide-[var(--line)] text-sm">
            @foreach ($preview as $p)
                <li class="py-2 {{ $p['passes'] ? '' : 'opacity-50' }}">
                    <a href="{{ $p['url'] }}" target="_blank" rel="noopener nofollow" class="font-semibold hover:underline">{{ $p['title'] }}</a>
                    <span class="block faint text-xs">{{ $p['date'] ?? 'без даты' }}{{ $p['links'] ? ' · связей: '.$p['links'] : '' }}
                        {{-- A232 · куда попадёт --}}
                        · @if (! $p['passes']){{ ($p['verdict'] ?? null) === 'drop' ? 'не по теме' : 'не проходит фильтр слов' }}@elseif (($p['verdict'] ?? null) === 'publish')сразу на сайт@else на проверку{{ ! empty($p['flags']) ? ': '.implode(', ', $p['flags']) : '' }}@endif
                        @isset($p['topic'])· тема {{ $p['topic'] }}@endisset</span>
                </li>
            @endforeach
        </ol>
    </section>
@endif

@if ($latest->isNotEmpty())
    <section class="card p-5">
        <h2 class="font-display font-bold text-lg mb-2">Последние новости</h2>
        <ol class="divide-y divide-[var(--line)] text-sm">
            @foreach ($latest as $n)
                <li class="py-2"><a href="{{ route('admin.resource.edit', ['news', $n->id]) }}" class="font-semibold hover:underline">{{ $n->title }}</a>
                    <span class="block faint text-xs">{{ $n->published_at?->diffForHumans() }} · {{ \App\Models\NewsItem::STATUSES[$n->status] }}</span></li>
            @endforeach
        </ol>
    </section>
@endif

@if ($source->terms_note)
    <section class="card p-5 text-sm"><h2 class="font-semibold mb-1">Условия сайта</h2><p class="muted whitespace-pre-line">{{ $source->terms_note }}</p></section>
@endif
