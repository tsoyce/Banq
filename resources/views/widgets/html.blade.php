{{-- A62 · Свой блок: текст/HTML, очищенный тем же санитайзером, что и статьи. --}}
@if (filled($d['html'] ?? ''))
<section class="{{ ($s['card'] ?? true) ? 'card w-card' : '' }}" data-reveal>
    @if ($w['title'])<h2 class="w-title mb-3">{{ $w['title'] }}</h2>@endif
    <div class="prose-banq !p-0 !text-base">{!! $d['html'] !!}</div>
</section>
@endif
