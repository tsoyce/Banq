{{-- A13 · Главная. A61: собрана из виджетов (админка → Контент → Виджеты): верх во всю ширину, основная колонка, правая колонка.
     Набор по умолчанию — App\Widgets\WidgetRegistry::defaults(); данные — App\Widgets\WidgetData. --}}
@extends('layouts.app')

@section('content')
@php($reg = app(\App\Widgets\WidgetRegistry::class))
<h1 class="sr-only">{{ settings('site.name') }} — {{ settings('site.tagline') }}</h1>
<div class="home space-y-5">
    @foreach ($reg->for('home_top') as $w)
        @include('widgets._item', ['w' => $w, 'area' => 'top'])
    @endforeach

    <div class="grid xl:grid-cols-[minmax(0,1fr)_340px] gap-5 items-start">
        <div class="space-y-5 min-w-0">
            @foreach ($reg->for('home_main') as $w)
                @include('widgets._item', ['w' => $w, 'area' => 'main'])
            @endforeach
        </div>
        <aside class="space-y-5 min-w-0" aria-label="Колонка справа">
            @foreach ($reg->for('home_aside') as $w)
                @include('widgets._item', ['w' => $w, 'area' => 'aside'])
            @endforeach
        </aside>
    </div>
</div>
@endsection
