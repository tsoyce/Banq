{{-- A46 · Флаг. code — код флага/страны (KZ, eu, gb-sct) или currency — код валюты (USD → флаг США).
     round — кружок, c — классы (размер), fallback — буквы, если флага нет, tip — подсказка. Источник — App\Support\Flags.
     A405 · Компонент, а не @include: подключённый шаблон видит переменные страницы, и $currency депозита (USD)
     перебивал code — на странице вклада все флаги становились американскими (раньше так же утекал $title, A284). --}}
@props(['code' => null, 'currency' => null, 'round' => false, 'c' => '', 'fallback' => false, 'tip' => null])
{!! \App\Support\Flags::img($currency !== null ? \App\Support\Flags::forCurrency($currency) : $code, $c, $round, $fallback, $tip) !!}
