{{-- A102 · «Новости о …» на страницах банка и платёжной системы: новости рынка, связанные с сущностью. $about, $title, $limit --}}
@php($aboutNews = \App\Models\NewsItem::query()->feed()->about($about)->limit($limit ?? 5)->get())
@if ($aboutNews->isNotEmpty())
    <section class="card p-5 sm:p-6 {{ $class ?? '' }}" data-reveal>
        <div class="flex items-center justify-between gap-3 mb-1">
            <h2 class="font-display font-bold text-xl flex items-center gap-2">@include('partials.icon', ['i' => 'trend', 'c' => 'w-5 h-5 text-[var(--brand-2)]']) {{ $title ?? 'Новости' }}</h2>
            @if ($about instanceof \App\Models\Bank)<a href="{{ route('news.index', ['bank' => $about->slug]) }}" class="text-sm muted hover:text-[var(--text)] shrink-0">Все →</a>@endif
        </div>
        <ol class="news-list mnews-list is-narrow">
            @foreach ($aboutNews as $n)<li>@include('news._row', ['n' => $n, 'compact' => true])</li>@endforeach
        </ol>
    </section>
@endif
