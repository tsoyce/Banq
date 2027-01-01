{{-- A262 · «От автора»: основатель крупно (подпись TA), его свежие статьи и обзоры, авторский рейтинг банков.
     Данные — WidgetData::typeAuthor; без автора или без его материалов блок не показывается.
     A617 · «Сколько показать» = 0 — одной строкой: имя, девиз и ссылки. --}}
@php($u = $d['user'] ?? null)
@php($posts = $d['posts'] ?? collect())
@if ($u && ($d['total'] ?? 0))
<section class="card author-w {{ $narrow ? 'is-narrow' : '' }} {{ $posts->isEmpty() ? 'is-line' : '' }}" data-reveal aria-label="{{ $w['title'] ?: 'От автора' }}">
    <img src="{{ asset('images/brand/ta-tsoy.svg') }}" alt="" class="author-w-mark" aria-hidden="true">
    <div class="author-w-who">
        @if ($posts->isNotEmpty())<p class="kicker">{{ $w['title'] ?: 'От автора' }}</p>@endif
        <a href="{{ route('author') }}" class="author-w-person group">
            <span class="author-w-ava">
                @if ($u->avatarUrl())<img src="{{ $u->avatarUrl() }}" {{ img_attrs($u->avatarUrl(), '64px') }} alt="">@else<img src="{{ asset('images/brand/ta-tsoy.svg') }}" alt="" class="is-mono">@endif
            </span>
            <span class="min-w-0">
                <span class="author-w-name">{{ $u->name }}</span>
                <span class="block text-sm muted">{{ settings('author.headline', 'Основатель TSOY.IN') }}</span>
            </span>
        </a>
        @if (settings('author.slogan'))<p class="author-w-slogan">{{ settings('author.slogan') }}</p>@endif
        <div class="flex flex-wrap gap-2 mt-auto">
            <a href="{{ route('author') }}#posts" class="btn btn-primary !py-2">{{ $d['total'] }} {{ plural($d['total'], 'публикация', 'публикации', 'публикаций') }} @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>
            @if ($d['top']->isNotEmpty())<a href="{{ route('ratings', ['by' => 'author']) }}#table" class="btn btn-ghost !py-2">@include('partials.icon', ['i' => 'crown', 'c' => 'w-4 h-4']) Мой рейтинг</a>@endif
        </div>
    </div>

    @if ($posts->isNotEmpty())
    <ol class="author-w-posts">
        @foreach ($posts as $p)
            <li><a href="{{ $p->url() }}" class="author-w-post group">
                <span class="author-w-cover">@include('blog._cover', ['post' => $p, 'imgSizes' => '(min-width: 1024px) 240px, 96px'])</span>
                <span class="min-w-0">
                    <span class="news-meta">{{ ($p->section?->is_active ? $p->section->name : null) ?? $p->kindLabel() }} · {{ day_format($p->published_at) }}</span>
                    <span class="author-w-title">{{ $p->title }}</span>
                </span>
            </a></li>
        @endforeach
    </ol>
    @endif

    @if ($d['top']->isNotEmpty() && ! $narrow)
        <a href="{{ route('ratings', ['by' => 'author']) }}#table" class="author-w-rating">
            <span class="kicker">Авторский рейтинг банков</span>
            @foreach ($d['top'] as $n => $sc)
                <span class="author-w-rank"><b>{{ $n + 1 }}</b> {{ $sc->bank->displayName() }} <span class="tabular muted">{{ score_format($sc->score(\App\Enums\RatingKind::Author)) }}</span></span>
            @endforeach
        </a>
    @endif
</section>
@endif
