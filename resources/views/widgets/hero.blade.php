{{-- A62 · Hero-слайдер: главные материалы крупно (обложка на весь блок, затемнение, большой заголовок),
     автосмена с полосками прогресса, стрелки, свайп, пауза при наведении; справа — список «Главное» (наведение переключает слайд).
     Alpine heroSlider (resources/js/home.js). Без JS — первый слайд и обычные ссылки. --}}
@php($slides = $d['slides'] ?? collect())
@if ($slides->isNotEmpty())
@php($n = $slides->count())
@php($withList = ($s['list'] ?? true) && ! $narrow && $n > 1)
<section class="hero {{ $withList ? 'has-list' : '' }}" x-data="heroSlider({{ $n }}, {{ (int) ($s['interval'] ?? 7) }})" @mouseenter="hold(true)" @mouseleave="hold(false)" @focusin="hold(true)" @focusout="hold(false)"
         aria-roledescription="карусель" aria-label="{{ $w['title'] ?: 'Главное' }}" data-reveal>
    <div class="hero-stage" @touchstart.passive="touch($event)" @touchend.passive="swipe($event)" @keydown.left.prevent="prev()" @keydown.right.prevent="next()">
        @foreach ($slides as $i => $p)
            <a href="{{ $p->url() }}" class="hero-slide {{ $i === 0 ? 'is-on' : '' }}" :class="{ 'is-on': cur === {{ $i }} }" :aria-hidden="cur !== {{ $i }}" :tabindex="cur === {{ $i }} ? 0 : -1"
               aria-roledescription="слайд" aria-label="{{ $i + 1 }} из {{ $n }}: {{ $p->title }}" @if ($i > 0) aria-hidden="true" tabindex="-1" @endif>
                <span class="hero-media">@include('blog._cover', ['post' => $p, 'eager' => $i === 0, 'c' => 'hero-img', 'imgSizes' => '(min-width: 1024px) 820px, 100vw'])</span>
                <span class="hero-shade" aria-hidden="true"></span>
                <span class="hero-body">
                    <span class="hero-meta">
                        @if ($p->category)<span class="hero-chip" style="--c: {{ $p->category->colorOrDefault() }}">{{ $p->category->name }}</span>@else<span class="hero-chip">{{ $p->kindLabel() }}</span>@endif
                        @if ($p->is_featured)<span class="hero-chip is-star">@include('partials.icon', ['i' => 'star', 'c' => 'w-3 h-3']) главное</span>@endif
                        @if ($p->published_at)<span class="opacity-75">{{ $p->published_at->isToday() ? 'сегодня, '.$p->published_at->format('H:i') : $p->published_at->translatedFormat('j F') }}</span>@endif
                    </span>
                    <span class="hero-title">{{ $p->title }}</span>
                    @if ($p->lead)<span class="hero-lead">{{ $p->lead }}</span>@endif
                    <span class="hero-by">
                        @if ($p->author)@include('partials.avatar', ['u' => $p->author, 'c' => '!w-8 !h-8 text-xs']) <b>{{ $p->author->name }}</b> · @endif
                        {{ $p->reading_minutes }} мин чтения
                        <span class="hero-go">Читать @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</span>
                    </span>
                </span>
            </a>
        @endforeach
        @if ($n > 1)
            <div class="hero-nav">
                <button type="button" class="hero-btn" @click="prev()" aria-label="Предыдущий">@include('partials.icon', ['i' => 'back', 'c' => 'w-[18px] h-[18px]'])</button>
                <button type="button" class="hero-btn" @click="next()" aria-label="Следующий">@include('partials.icon', ['i' => 'arrow', 'c' => 'w-[18px] h-[18px]'])</button>
            </div>
            <div class="hero-bars" role="tablist" aria-label="Слайды">
                @foreach ($slides as $i => $p)
                    <button type="button" role="tab" class="hero-bar {{ $i === 0 ? 'is-on' : '' }}" :class="{ 'is-on': cur === {{ $i }}, 'is-past': cur > {{ $i }} }" @click="go({{ $i }})" :aria-selected="cur === {{ $i }}" aria-label="Слайд {{ $i + 1 }}"><i></i></button>
                @endforeach
            </div>
        @endif
    </div>
    @if ($withList)
        <div class="hero-list">
            <p class="hero-list-head"><span class="dot"></span> {{ $w['title'] ?: 'Главное' }}</p>
            <ol>
                @foreach ($slides as $i => $p)
                    <li>
                        <a href="{{ $p->url() }}" class="hero-item {{ $i === 0 ? 'is-on' : '' }}" :class="{ 'is-on': cur === {{ $i }} }" @mouseenter="go({{ $i }})" @focus="go({{ $i }})">
                            <span class="hero-thumb">@include('blog._cover', ['post' => $p, 'c' => '', 'imgSizes' => '96px'])</span>
                            <span class="min-w-0">
                                <span class="hero-item-title">{{ $p->title }}</span>
                                <span class="hero-item-meta">{{ $p->category?->name ?? $p->kindLabel() }}@if ($p->published_at) · {{ $p->published_at->isToday() ? $p->published_at->format('H:i') : $p->published_at->translatedFormat('j M') }}@endif</span>
                            </span>
                            <i class="hero-item-bar" aria-hidden="true"></i>
                        </a>
                    </li>
                @endforeach
            </ol>
            <a href="{{ route('blog.index') }}" class="hero-list-all">Весь журнал @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>
        </div>
    @endif
</section>
@endif
