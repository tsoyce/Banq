{{-- A619 · Карта в каталоге: цвет банка и главное число, выгравированное линиями (какое — решает порядок: CardOffer::figure).
     $o — App\Services\Cards\CardOffer, $sort — порядок списка. Реалистичная карта осталась на странице самой карты. --}}
@php
    $c = $o->card;
    $bank = $c->bank;
    $href = route('cards.show', $c);
    [$num, $note] = $o->figure($sort ?? 'score');
    $color = $c->color ?: ($bank->brand_color ?: '#8b5cf6');
    $cmp = ['id' => $c->id, 'code' => $bank->mark(), 'color' => $color, 'name' => $c->name];
@endphp
<article class="card lift card-plate" @if (($i ?? 0) < 6) data-reveal style="--d: {{ 0.03 * ($i ?? 0) }}s" @endif>
    <span class="plate-art" style="--c: {{ $color }}" role="img" aria-label="{{ $num ? $note : $c->name }}">
        <canvas data-lines="{{ $num ? 't:'.$num : 'none' }}" data-s="7" data-z="1.5"></canvas>
        <span class="plate-art-code">{{ $bank->mark() }}</span>
    </span>
    <div class="card-plate-in">
        <h3 class="card-plate-name"><a href="{{ $href }}" class="stretched">{{ $c->name }}</a></h3>
        <p class="text-sm muted">{{ $bank->displayName() }}, {{ mb_strtolower($c->kind->label()) }}@if ($c->isBusiness()), для бизнеса@endif @if ($c->networks()->isNotEmpty())· {{ $c->networks()->map(fn ($n) => $n['tier']?->name ?? $n['system']->displayName())->unique()->implode(', ') }}@endif</p>
        <p class="text-[0.95rem] leading-snug mt-1 line-clamp-3">{{ \Illuminate\Support\Str::ucfirst($note) }}</p>
    </div>
    <div class="flex items-center gap-2 px-[0.6rem]">
        <span class="text-sm muted" title="Оценка Banq: из опубликованных условий, относительно лучших карт рынка">Оценка Banq <b class="tabular text-[var(--text)]">{{ score_format($o->score) }}</b></span>
        <span class="card-plate-act">
            @include('partials.fav', ['type' => 'card', 'id' => $c->id, 'on' => auth()->user()?->hasFavorite($c), 'wide' => false])
            <button type="button" class="cmp-btn" x-data :class="$store.cardCompare.has({{ $c->id }}) && 'is-on'" @click="$store.cardCompare.toggle(@js($cmp))" :aria-pressed="$store.cardCompare.has({{ $c->id }})"
                    :title="$store.cardCompare.has({{ $c->id }}) ? 'Убрать из сравнения' : 'Добавить к сравнению'" aria-label="Сравнить: {{ $c->name }}">
                <span x-show="!$store.cardCompare.has({{ $c->id }})">@include('partials.icon', ['i' => 'scale', 'c' => 'w-[18px] h-[18px]'])</span>
                <span x-show="$store.cardCompare.has({{ $c->id }})" x-cloak>@include('partials.icon', ['i' => 'check', 'c' => 'w-[18px] h-[18px]'])</span>
            </button>
        </span>
    </div>
</article>
