{{-- A13 · Главная. A61: собрана из виджетов (админка → Контент → Виджеты): верх во всю ширину, основная колонка, правая колонка.
     A617 · под колонками — «Главная · низ» во всю ширину; пустая колонка места не занимает.
     Набор по умолчанию — App\Widgets\WidgetRegistry::defaults(); данные — App\Widgets\WidgetData. --}}
@extends('layouts.app')

@section('content')
@php($reg = app(\App\Widgets\WidgetRegistry::class))
<h1 class="sr-only">{{ settings('site.name') }} — {{ settings('site.tagline') }}</h1>
<div class="home space-y-5">
    @foreach ($reg->for('home_top') as $w)
        @include('widgets._item', ['w' => $w, 'area' => 'top'])
    @endforeach

    @php($main = $reg->for('home_main'))
    @php($aside = $reg->for('home_aside'))
    @if ($main || $aside)
        <div class="grid {{ $main && $aside ? 'xl:grid-cols-[minmax(0,1fr)_340px]' : '' }} gap-5 items-start">
            @if ($main)
                <div class="space-y-5 min-w-0">
                    @foreach ($main as $w)
                        @include('widgets._item', ['w' => $w, 'area' => 'main'])
                    @endforeach
                </div>
            @endif
            @if ($aside)
                <aside class="space-y-5 min-w-0" aria-label="Колонка справа">
                    @foreach ($aside as $w)
                        @include('widgets._item', ['w' => $w, 'area' => 'aside'])
                    @endforeach
                </aside>
            @endif
        </div>
    @endif

    @foreach ($reg->for('home_bottom') as $w)
        @include('widgets._item', ['w' => $w, 'area' => 'bottom'])
    @endforeach
</div>
@endsection
