{{-- A578 · Живое сравнение 2–4 продуктов: столбец на продукт, строки — их цифры. Лучшая в строке не выбирается: у цифр разный смысл (ставка выше — лучше, плата выше — хуже). --}}
@php($labels = collect($cards)->flatMap(fn ($c) => array_column($c['figures'], 0))->unique()->values())
<div class="embed-compare prose-table">
    <table>
        <thead><tr><th scope="col"><span class="sr-only">Показатель</span></th>
            @foreach ($cards as $c)
                <th scope="col"><a href="{{ $c['url'] }}" class="embed-compare-head">@include('blog.embeds._visual')<span class="embed-main"><span class="embed-kind">{{ $c['kind'] }}</span><b>{{ $c['title'] }}</b>@if ($c['sub'])<span class="embed-sub">{{ $c['sub'] }}</span>@endif</span></a></th>
            @endforeach
        </tr></thead>
        <tbody>
            @foreach ($labels as $label)
                <tr><th scope="row">{{ $label }}</th>
                    @foreach ($cards as $c)
                        @php($f = collect($c['figures'])->first(fn ($x) => $x[0] === $label))
                        <td class="tabular {{ $f && $f[2] ? 'is-hl' : '' }}">{{ $f[1] ?? '—' }}</td>
                    @endforeach
                </tr>
            @endforeach
            <tr class="embed-compare-go"><th scope="row"></th>@foreach ($cards as $c)<td><a href="{{ $c['url'] }}">{{ $c['cta'] }} →</a></td>@endforeach</tr>
        </tbody>
    </table>
</div>
