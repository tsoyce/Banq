{{-- A135 · Разделы журнала плитками: иконка в цвете раздела, крупное число публикаций, свежие заголовки
     (первые три — крупно, остальные — компактной строкой).
     В узкой колонке — списком. Пусто (нет разделов с публикациями) — блока нет. --}}
@php($list = $d['sections'] ?? collect())
@if ($list->isNotEmpty())
<section class="space-y-4" data-reveal>
    @include('widgets._head', ['title' => $w['title'] ?: 'Разделы журнала', 'icon' => 'layers', 'href' => route('blog.index'), 'more' => 'Весь журнал'])
    @if ($narrow)
        <div class="card w-card space-y-1">
            @foreach ($list as $row)
                <a href="{{ $row['section']->url() }}" class="list-row group" style="--c: {{ $row['section']->colorOrDefault() }}">
                    <span class="jtab-icon">@include('partials.icon', ['i' => $row['section']->icon ?: 'news', 'c' => 'w-[18px] h-[18px]'])</span>
                    <span class="min-w-0 flex-1 font-semibold">{{ $row['section']->name }}</span>
                    <span class="tabular text-sm muted">{{ $row['count'] }}</span>
                </a>
            @endforeach
        </div>
    @else
        {{-- первые три раздела — крупно со свежими заголовками, остальные — компактной строкой --}}
        <div class="jsec-grid">
            @foreach ($list->take(3) as $i => $row)
                @php($sec = $row['section'])
                <article class="card lift jsec" style="--c: {{ $sec->colorOrDefault() }}; --d: {{ $i * 0.04 }}s" data-reveal>
                    <div class="flex items-start justify-between gap-3">
                        <span class="section-mark !w-11 !h-11 !rounded-[0.85rem]" aria-hidden="true">@include('partials.icon', ['i' => $sec->icon ?: 'news', 'c' => 'w-5 h-5'])</span>
                        <span class="jsec-n tabular" aria-label="{{ $row['count'] }} {{ plural($row['count'], 'публикация', 'публикации', 'публикаций') }}">{{ $row['count'] }}</span>
                    </div>
                    <h3 class="font-display font-bold text-xl mt-4"><a href="{{ $sec->url() }}" class="stretched">{{ $sec->name }}</a></h3>
                    @if ($sec->tagline)<p class="jsec-tag text-sm muted mt-1 line-clamp-2">{{ $sec->tagline }}</p>@endif
                    @if ($row['posts']->isNotEmpty())
                        <ul class="jsec-heads">
                            @foreach ($row['posts'] as $p)
                                <li><a href="{{ $p->url() }}" class="line-clamp-2">{{ $p->title }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            @endforeach
        </div>
        @if ($list->count() > 3)
            <div class="jsec-mini">
                @foreach ($list->slice(3) as $row)
                    @php($sec = $row['section'])
                    <a href="{{ $sec->url() }}" class="card lift jsec-chip" style="--c: {{ $sec->colorOrDefault() }}" @if ($sec->tagline) title="{{ $sec->tagline }}" @endif>
                        <span class="jtab-icon">@include('partials.icon', ['i' => $sec->icon ?: 'news', 'c' => 'w-[18px] h-[18px]'])</span>
                        <span class="min-w-0 flex-1 font-semibold truncate">{{ $sec->name }}</span>
                        <span class="jsec-chip-n tabular">{{ $row['count'] }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    @endif
</section>
@endif
