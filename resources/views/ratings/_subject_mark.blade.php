{{-- A281 · Знак предмета авторского рейтинга: банк, карта, продукт банка, платёжная система или плюшка. $m, $c — классы размера. --}}
@switch(true)
    @case($m instanceof \App\Models\Bank){{ $m->markHtml($c ?? '') }}@break
    @case($m instanceof \App\Models\Card)<span class="perk-plastic {{ $c ?? '' }}" style="background: {{ $m->swatch() }}"></span>@break
    @case($m instanceof \App\Models\PaymentSystem)<span class="perk-mark {{ $c ?? '' }}" style="background: {{ $m->gradient() }}">{{ $m->mark() }}</span>@break
    @case($m instanceof \App\Models\Perk)@include('perks._mark', ['perk' => $m, 'c' => $c ?? ''])@break
    @default{{ $m->bank?->markHtml($c ?? '') }}
@endswitch
