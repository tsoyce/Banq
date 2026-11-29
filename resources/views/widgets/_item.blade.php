{{-- A61 · Один виджет главной: $w — ['id', 'type', 'title', 'settings'], $area — top | main | aside. Данные — App\Widgets\WidgetData. --}}
@php($d = app(\App\Widgets\WidgetData::class)->for($w))
@includeIf('widgets.'.$w['type'], ['w' => $w, 's' => $w['settings'], 'd' => $d, 'area' => $area, 'narrow' => $area === 'aside'])
