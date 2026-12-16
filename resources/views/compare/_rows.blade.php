{{-- A440 · Строки таблицы сравнения в формате CompareType::rows(): подзаголовок группы или строка со значениями.
     Лучшее значение выделено (win); $diff — страница с переключателем «Только различия»; $spare — пустая колонка «Добавить».
     Общие строки (CompareExtras: авторские рейтинги, плюшки) рисуются этим же шаблоном и на страницах вкладов и карт. --}}
@foreach ($rows as $row)
    @if (isset($row['group']))
        <tr class="cmp-group"><th scope="row" colspan="{{ $items->count() + 1 + ($spare ? 1 : 0) }}">{{ $row['group'] }}</th></tr>
        @continue
    @endif
    @php
        $vals = $items->map(fn ($m) => (string) $row['value']($m));
        // A524 · строка, где ни у кого нет значения («—» во всех колонках), — шум: не рисуем
        $blank = $items->isNotEmpty() && $vals->every(fn ($v) => in_array(trim(html_entity_decode(strip_tags($v))), ['', '—', '–', '-'], true));
        $num = $row['num'] ?? null;
        $nums = $num ? $items->map(fn ($m) => $num($m)) : collect();
        $known = $nums->filter(fn ($v) => $v !== null);
        $best = $known->count() > 1 && $known->unique()->count() > 1 ? (($row['dir'] ?? 'max') === 'min' ? $known->min() : $known->max()) : null;
        $same = $items->count() > 1 && $vals->unique()->count() === 1;
        if ($same) { $best = null; } // числа разные, а на экране одинаково (4,68 и 4,71 → «4,7») — не выделяем
    @endphp
    @continue($blank)
    <tr @if ($same && $diff) x-show="!diff" @endif class="{{ ($row['small'] ?? false) ? 'cmp-sub' : '' }}">
        <th scope="row">@if (isset($row['link']))<a href="{{ $row['link'] }}" class="hover:underline">{{ $row['label'] }}</a>@else{{ $row['label'] }}@endif</th>
        @foreach ($items as $k => $m)
            @php $v = $nums[$k] ?? null; $href = isset($row['href']) ? $row['href']($m) : null; @endphp
            <td class="{{ $best !== null && $v !== null && (float) $v === (float) $best ? 'win' : '' }} {{ ($row['big'] ?? false) ? 'text-xl font-bold' : '' }}">
                @if ($href)<a href="{{ $href }}" target="_blank" rel="noopener nofollow" class="hover:underline"><span>{{ $vals[$k] }}</span></a>@else<span>{{ $vals[$k] }}</span>@endif
            </td>
        @endforeach
        @if ($spare)<td></td>@endif
    </tr>
@endforeach
