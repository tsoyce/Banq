{{-- A578 · Лицо карточки: знак банка, пластик / градиент системы или картинка (уровень карты, плюшка) --}}
@if ($c['mark']){!! $c['mark'] !!}
@elseif ($c['img'])<span class="embed-img"><img src="{{ $c['img'] }}" alt="" loading="lazy" decoding="async"></span>
@elseif ($c['plastic'])<span class="embed-plastic" style="background: {{ $c['plastic'] }}"></span>
@endif
