{{-- A37 · Живая вставка строкой: лицо, название, две главные цифры. A578: общий вид для всех продуктов (данные — EmbedCard). --}}
<a href="{{ $c['url'] }}" class="embed" data-type="{{ $c['type'] }}">
    @include('blog.embeds._visual')
    <span class="embed-main"><span class="embed-kind">{{ $c['kind'] }}</span><b class="embed-title">{{ $c['title'] }}</b>@if ($c['sub'])<span class="embed-sub">{{ $c['sub'] }}</span>@endif</span>
    @foreach (array_slice($c['figures'], 0, 2) as [$label, $value, $hl])
        <span class="embed-figure {{ $loop->first ? '' : 'max-sm:hidden' }}"><span class="embed-kind">{{ $label }}</span><b class="tabular">{{ $value }}</b></span>
    @endforeach
    <span class="embed-go" aria-hidden="true">→</span>
</a>
