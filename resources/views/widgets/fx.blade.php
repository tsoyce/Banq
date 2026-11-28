{{-- A62 · Курсы валют (карточка A40). --}}
@if ($d['fx'] ?? null)@include('partials.fx-card', ['fx' => $d['fx']])@endif
