{{-- A603 · Чат поддержки (Tajelo): кнопка в углу. До щелчка с Tajelo грузится только этот файл. Билет вошедшего — /chat/ticket --}}
@if (\App\Support\Chat\SupportChat::shown())
@php($chat = \App\Support\Chat\SupportChat::config())
<script {{ new \Illuminate\View\ComponentAttributeBag(array_filter([
    'src' => $chat['src'],
    'data-chat' => $chat['key'],
    'data-color' => $chat['color'],
    'data-visitor-url' => auth()->check() ? route('chat.ticket', [], false) : null,
    'data-login' => auth()->guest() && \App\Support\Sso\SsoConfig::ready() ? route('sso.login', [], false) : null,
])) }} defer></script>
@endif
