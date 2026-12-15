{{-- A407: основной знак TSOY — TSOY.IN ядро группы. A369: знак в цвете tsoy.in. A13 · Логотип. A56: фирменный знак TA (public/images/brand/ta.svg) в «чернильной» пилюле + название сайта.
     Свой файл логотипа из настроек (Сайт → Основное) заменяет всё целиком. --}}
<a href="{{ url('/') }}" class="logo" aria-label="{{ settings('site.name') }} — на главную">
    @if (settings('site.logo'))
        <img src="{{ settings('site.logo') }}" alt="{{ settings('site.name') }}" class="h-10 w-auto">
    @else
        <span class="logo-pill">
            <img src="{{ asset('images/brand/ta.svg') }}" alt="" class="logo-mark" width="29" height="17">
            {{ settings('site.name') }}
        </span>
    @endif
</a>
