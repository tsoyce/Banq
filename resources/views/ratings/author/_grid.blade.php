{{-- A281 · Карточки авторских рейтингов с топ-3 — на /ratings/author и /ratings. $ratings — с relation top. --}}
@use('App\Services\Ratings\AuthorSubjects')
@if ($ratings->isEmpty())
    <div class="card p-10 text-center muted" data-reveal>Первый авторский рейтинг готовится.</div>
@else
<div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4 lg:gap-6">
    @foreach ($ratings as $i => $r)
        <a href="{{ $r->url() }}" class="card lift p-6 flex flex-col gap-4 {{ $r->is_featured && $i === 0 ? 'card-brand md:col-span-2 xl:col-span-1' : '' }}" data-reveal style="--d: {{ min($i, 6) * 0.05 }}s">
            @if ($r->is_featured && $i === 0)<div class="orb-soft"></div>@endif
            <div class="relative flex items-center justify-between gap-3">
                <span class="chip {{ $r->is_featured && $i === 0 ? '!bg-white/15 !text-white' : '' }}">@include('partials.icon', ['i' => AuthorSubjects::meta($r->subject)['icon'], 'c' => 'w-3.5 h-3.5']) {{ AuthorSubjects::meta($r->subject)['label'] }}</span>
                @include('partials.icon', ['i' => 'arrow', 'c' => 'w-5 h-5 opacity-60'])
            </div>
            <div class="relative">
                <h2 class="font-display font-bold text-2xl leading-tight">{{ $r->title }}</h2>
                @if ($r->lead)<p class="text-sm mt-1.5 line-clamp-2 {{ $r->is_featured && $i === 0 ? 'text-white/80' : 'muted' }}">{{ $r->lead }}</p>@endif
            </div>
            <ol class="relative mt-auto space-y-2">
                @foreach ($r->top as $e)
                    <li class="flex items-center gap-3">
                        <span class="w-4 text-sm font-bold tabular {{ $loop->first ? '' : 'opacity-60' }}">{{ $e->place }}</span>
                        @include('ratings._subject_mark', ['m' => $e->rateable, 'c' => '!w-8 !h-8'])
                        <span class="flex-1 min-w-0 font-medium truncate">{{ AuthorSubjects::name($e->rateable) }}</span>
                        <b class="tabular">{{ $r->fmt($e->total) }}</b>
                    </li>
                @endforeach
            </ol>
        </a>
    @endforeach
</div>
@endif
