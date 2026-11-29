{{-- A100 · О сборщике BanqBot: ссылка из User-Agent. Что берём, как часто, как отказаться. --}}
@extends('layouts.app', ['title' => 'BanqBot — сборщик новостей и тарифов', 'description' => 'Как работает BanqBot: что он собирает, как часто ходит и как запретить ему обход.'])

@section('content')
<article class="card p-7 sm:p-10 max-w-3xl space-y-5" data-reveal>
    <h1 class="font-display font-bold text-4xl leading-[1.05]">Banq<span class="text-grad">Bot</span></h1>
    <p class="muted text-lg">Сборщик {{ settings('site.name') }}: собирает заголовки новостей финансового рынка и публичные тарифы банков, чтобы показывать их со ссылкой на первоисточник.</p>
    <ul class="space-y-3">
        <li><b>Что берём.</b> Из лент RSS/Atom — заголовок, короткий анонс (до {{ config('banq.news.summary_chars') }} знаков), дату и ссылку. Полные тексты и фотографии не копируем. С сайтов банков — открытые условия продуктов (ставки, тарифы), которые потом проверяет человек.</li>
        <li><b>Как ходим.</b> Соблюдаем <code>robots.txt</code> (группа <code>BanqBot</code> или <code>*</code>) и <code>Crawl-delay</code>, делаем паузу между запросами к одному сайту, используем условные запросы (ETag / Last-Modified), ленту одного сайта — не чаще раза в 10–60 минут.</li>
        <li><b>Как отказаться.</b> Добавьте в <code>robots.txt</code>:<pre class="plate p-3 mt-2 text-sm font-mono">User-agent: BanqBot
Disallow: /</pre> или напишите нам — уберём источник вручную.</li>
    </ul>
    <p class="faint text-sm">User-Agent: <code>{{ config('banq.crawl.user_agent') }}</code></p>
</article>
@endsection
