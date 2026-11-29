{{--
    A90 · Народный рейтинг на странице продукта (вклад, карта, пакет, платёжная система): лента отзывов + форма рядом.
    $target — модель предмета, $kicker — подпись секции. Данные собирает ReviewFeed — контроллеры страниц не трогаем.
--}}
@php($feed = app(\App\Services\Reviews\ReviewFeed::class)->page($target))
<div class="grid lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] gap-5 items-start">
    @include('reviews._section', $feed + ['kicker' => $kicker ?? 'народный рейтинг'])
    <div class="lg:sticky lg:top-[88px]">
        @include('reviews._form', ['target' => $target, 'type' => $feed['reviewType'], 'mine' => $feed['mine']])
    </div>
</div>
