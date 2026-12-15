{{-- A461 · Почта: через какой сервис уходят письма, ключ, обратный адрес, тестовое письмо --}}
@extends('layouts.admin', ['title' => 'Почта'])

@section('content')
<div class="flex flex-wrap items-end gap-3">
    <div>
        <p class="kicker">Сайт</p>
        <h1 class="font-display font-bold text-3xl">Почта</h1>
    </div>
    <span class="chip ml-auto"><span class="status-dot {{ $ready ? 'status-approved' : 'status-pending' }}"></span> {{ $via }}</span>
</div>

<div class="grid xl:grid-cols-[1fr_380px] gap-4 mt-6">
    <form method="POST" action="{{ route('admin.mail.update') }}" class="card p-6 grid sm:grid-cols-2 gap-4" x-data="{ p: @js(old('provider', $provider)) }">
        @csrf @method('PUT')
        <h2 class="sm:col-span-2 font-display font-bold text-lg">Сервис</h2>
        <div class="sm:col-span-2 flex flex-wrap gap-2">
            <label class="chip cursor-pointer"><input type="radio" name="provider" value="" x-model="p"> из .env</label>
            @foreach ($providers as $code => $pr)
                <label class="chip cursor-pointer"><input type="radio" name="provider" value="{{ $code }}" x-model="p"> {{ $pr['label'] }}</label>
            @endforeach
        </div>

        <template x-if="p === 'smtp'"><div class="contents">
            <label class="field"><span>Сервер</span><input name="host" class="input mono" value="{{ old('host', settings('mail.host')) }}" placeholder="smtp.example.com" autocomplete="off"></label>
            <label class="field"><span>Порт</span><input name="port" type="number" class="input mono" value="{{ old('port', settings('mail.port') ?: 587) }}"></label>
        </div></template>
        <template x-if="p === 'brevo' || p === 'smtp'">
            <label class="field"><span>Логин SMTP</span><input name="login" class="input mono" value="{{ old('login', settings('mail.login')) }}" autocomplete="off" spellcheck="false"></label>
        </template>
        <template x-if="p !== ''">
            <label class="field"><span x-text="p === 'resend' ? 'API-ключ' : (p === 'brevo' ? 'SMTP-ключ' : 'Пароль')"></span>
                <input name="key" type="password" class="input mono" autocomplete="new-password" placeholder="{{ $masked ? $masked.' — не меняется, если пусто' : '' }}"></label>
        </template>

        <label class="field"><span>Адрес отправителя</span><input name="from_address" type="email" class="input mono" value="{{ old('from_address', settings('mail.from_address') ?: $from) }}" placeholder="no-reply@example.com"></label>
        <label class="field"><span>Имя отправителя</span><input name="from_name" class="input" value="{{ old('from_name', settings('mail.from_name') ?: $fromName) }}" maxlength="80"></label>

        <div class="sm:col-span-2 space-y-2">
            @foreach (['provider', 'key', 'login', 'host', 'port', 'from_address', 'from_name'] as $f)
                @error($f)<p class="error text-sm">{{ $message }}</p>@enderror
            @endforeach
            <button class="btn btn-primary">Сохранить</button>
        </div>
    </form>

    <aside class="space-y-4">
        <form method="POST" action="{{ route('admin.mail.test') }}" class="card p-6 space-y-3">
            @csrf
            <h2 class="font-display font-bold text-lg">Тестовое письмо</h2>
            <label class="field"><span>Кому</span><input name="to" type="email" class="input mono" value="{{ old('to', auth()->user()->email) }}" required></label>
            @error('to')<p class="error text-sm">{{ $message }}</p>@enderror
            <button class="btn btn-outline">Отправить</button>
            @if ($result)
                <p class="text-sm flex items-start gap-2"><span class="status-dot mt-1.5 {{ $result[0] ? 'status-approved' : 'status-rejected' }}"></span><span class="break-words">{{ $result[1] }}</span></p>
            @endif
        </form>
        <section class="card p-6 space-y-2 text-sm">
            <p class="cell-label">Настройка домена</p>
            <p>Записи DNS (SPF, DKIM) выдаёт сервис после добавления домена. Порядок — в <span class="mono">docs/MAIL.md</span>.</p>
        </section>
    </aside>
</div>
@endsection
