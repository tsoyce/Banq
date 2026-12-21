{{-- A578 · Живая вставка большой карточкой: лицо крупно, до четырёх цифр, особенности, кнопка. Цифры берутся из каталога при каждом показе. --}}
<a href="{{ $c['url'] }}" class="embed-card" data-type="{{ $c['type'] }}">
    <span class="embed-card-head">
        @include('blog.embeds._visual')
        <span class="embed-main"><span class="embed-kind">{{ $c['kind'] }}</span><b class="embed-card-title">{{ $c['title'] }}</b>@if ($c['sub'])<span class="embed-sub">{{ $c['sub'] }}</span>@endif</span>
    </span>
    @if ($c['figures'])
        <span class="embed-card-figs">
            @foreach (array_slice($c['figures'], 0, 4) as [$label, $value, $hl])
                <span class="{{ $hl ? 'is-hl' : '' }}"><span class="embed-kind">{{ $label }}</span><b class="tabular">{{ $value }}</b></span>
            @endforeach
        </span>
    @endif
    @if ($c['chips'])<span class="embed-card-chips">@foreach ($c['chips'] as $chip)<span>{{ $chip }}</span>@endforeach</span>@endif
    <span class="embed-card-cta">{{ $c['cta'] }} <span aria-hidden="true">→</span></span>
</a>
