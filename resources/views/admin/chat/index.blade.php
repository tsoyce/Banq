{{-- A603 · Чат поддержки: код вставки из Tajelo, секрет чата, вкл/выкл --}}
@extends('layouts.admin', ['title' => 'Чат поддержки'])

@section('content')
<div class="flex flex-wrap items-end gap-3">
    <div>
        <p class="kicker">Сайт</p>
        <h1 class="font-display font-bold text-3xl">Чат поддержки</h1>
    </div>
    @if ($panel)<a href="{{ $panel }}index.php?r=sitechat" class="btn btn-outline ml-auto" target="_blank" rel="noopener">@include('partials.icon', ['i' => 'external', 'c' => 'w-4 h-4']) Tajelo</a>@endif
</div>

<form method="POST" action="{{ route('admin.chat.update') }}" class="card p-6 grid gap-4 mt-6 max-w-3xl">
    @csrf @method('PUT')
    <label class="flex items-center gap-2.5 font-semibold"><input type="checkbox" name="on" value="1" @checked(old('_token') ? old('on') : $on)> Показывать на сайте</label>
    <label class="field"><span>Код вставки</span>
        <textarea name="code" rows="4" class="input mono" autocomplete="off" spellcheck="false" placeholder="&lt;script src=…">{{ old('code', $code) }}</textarea></label>
    @error('code')<p class="error text-sm">{{ $message }}</p>@enderror
    <label class="field"><span>Секрет</span>
        <input name="secret" type="password" class="input mono" autocomplete="new-password" placeholder="{{ $hasSecret ? 'не меняется, если пусто' : '' }}"></label>
    @unless ($hasSecret)<p class="muted text-sm">Без секрета вошедшие пишут в чат гостями.</p>@endunless
    @error('secret')<p class="error text-sm">{{ $message }}</p>@enderror
    <div><button class="btn btn-primary">Сохранить</button></div>
</form>
@endsection
