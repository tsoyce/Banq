{{-- A288 · Вход через TSOY ID: подключение ссылкой установки, ручные реквизиты, проверка связи, адреса для карточки портала --}}
@extends('layouts.admin', ['title' => 'Вход через '.$name])

@section('content')
<div class="flex flex-wrap items-end gap-3">
    <div>
        <p class="kicker">Сайт</p>
        <h1 class="font-display font-bold text-3xl">Вход через {{ $name }}</h1>
    </div>
    <span class="chip ml-auto">@if ($ready)<span class="status-dot status-approved"></span> подключено @else<span class="status-dot status-pending"></span> не подключено @endif</span>
</div>

<div class="grid xl:grid-cols-[1fr_380px] gap-4 mt-6">
    <div class="space-y-4">
        {{-- Ссылка установки --}}
        <form method="POST" action="{{ route('admin.sso.install') }}" class="card p-6 space-y-4">
            @csrf
            <div>
                <h2 class="font-display font-bold text-lg">{{ $ready ? 'Переподключить' : 'Подключить' }} ссылкой установки</h2>
                <p class="muted text-sm mt-1">В {{ $name }}: карточка портала → «Ссылка установки». Действует 30 минут, один раз; секрет при этом перевыпускается.</p>
            </div>
            <label class="field"><span>Ссылка или билет</span>
                <input name="link" class="input mono" value="{{ old('link', $ticket ? url('/sso/install.php').'?ticket='.$ticket : '') }}" placeholder="https://…/sso/install.php?ticket=…" required autocomplete="off" spellcheck="false"></label>
            @error('link')<p class="error text-sm">{{ $message }}</p>@enderror
            <button class="btn btn-primary">Подключить</button>
        </form>

        {{-- Вручную --}}
        <form method="POST" action="{{ route('admin.sso.update') }}" class="card p-6 grid sm:grid-cols-2 gap-4" x-data="{ open: {{ $errors->has('client_id') || $errors->has('client_secret') ? 'true' : 'false' }} }">
            @csrf @method('PUT')
            <div class="sm:col-span-2 flex items-center gap-3">
                <h2 class="font-display font-bold text-lg">Реквизиты вручную</h2>
                <button type="button" class="btn btn-ghost !py-1.5 text-sm ml-auto" x-show="!open" @click="open = true">Открыть</button>
            </div>
            <template x-if="open"><div class="contents">
                <label class="field"><span>client_id</span><input name="client_id" class="input mono" value="{{ old('client_id', $clientId) }}" required autocomplete="off"></label>
                <label class="field"><span>Секрет клиента</span><input name="client_secret" type="password" class="input mono" autocomplete="new-password" placeholder="{{ $ready ? 'не меняется, если пусто' : '' }}"></label>
                <label class="field"><span>Название на кнопке</span><input name="app_name" class="input" value="{{ old('app_name', settings('sso.app_name')) }}" maxlength="40" placeholder="TSOY ID"></label>
                <div class="sm:col-span-2 space-y-2">
                    @error('client_id')<p class="error text-sm">{{ $message }}</p>@enderror
                    @error('client_secret')<p class="error text-sm">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap gap-2">
                        <button class="btn btn-primary">Проверить и сохранить</button>
                        @if ($ready)<button name="forget" value="1" class="btn btn-outline" formnovalidate>Отключить</button>@endif
                    </div>
                </div>
            </div></template>
        </form>

        {{-- Проверка связи --}}
        <section class="card p-6 space-y-4">
            <div class="flex items-center gap-3">
                <h2 class="font-display font-bold text-lg">Проверка связи</h2>
                <form method="POST" action="{{ route('admin.sso.check') }}" class="ml-auto">@csrf<button class="btn btn-ghost !py-1.5 text-sm">Проверить</button></form>
            </div>
            @if ($checks)
                <ul class="plate !p-1.5 divide-y divide-[var(--line)]">
                    @foreach ($checks as [$what, $ok, $why])
                        <li class="flex items-start gap-3 px-3.5 py-3 text-sm">
                            <span class="status-dot mt-1.5 {{ $ok === true ? 'status-approved' : ($ok === false ? 'status-rejected' : 'status-pending') }}"></span>
                            <span><b class="block">{{ $what }}</b><span class="muted">{{ $why }}</span></span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <aside class="space-y-4">
        <section class="card p-6 space-y-3">
            <h2 class="font-display font-bold text-lg">Для карточки портала</h2>
            @foreach ($urls as $label => $url)
                <div><p class="cell-label">{{ $label }}</p><p class="mono text-sm break-all mt-1">{{ $url }}</p></div>
            @endforeach
        </section>
        <section class="card p-6 space-y-3 text-sm">
            <div><p class="cell-label">SSO</p><p class="mono break-all mt-1">{{ $issuer }}</p></div>
            @if ($clientId)<div><p class="cell-label">client_id</p><p class="mono break-all mt-1">{{ $clientId }}</p></div>@endif
            @if (! empty($owner['email']) || ! empty($owner['login']))<div><p class="cell-label">Подключил</p><p class="mt-1">{{ $owner['name'] ?? '' }} <span class="muted">{{ ($owner['email'] ?? '') ?: ($owner['login'] ?? '') }}</span></p></div>@endif
            <div><p class="cell-label">Привязано аккаунтов</p><p class="mt-1 font-semibold">{{ $linked }}</p></div>
        </section>
        {{-- A392 · Своя форма входа: выключена — «Войти» и «Регистрация» сразу ведут в SSO --}}
        <form method="POST" action="{{ route('admin.sso.local') }}" class="card p-6 space-y-3 text-sm">
            @csrf @method('PUT')
            <label class="switch"><span class="font-semibold">Своя форма входа и регистрации</span>
                <input type="hidden" name="on" value="0">
                <input type="checkbox" name="on" value="1" class="sr-only" @checked($localForm) @disabled(! $localAllowed) onchange="this.form.submit()"><i></i></label>
            @if (! $localAllowed)
                <p class="muted">Закрыта в .env: SSO_LOCAL_LOGIN=false.</p>
            @elseif (! $ready)
                <p class="muted">Пока {{ $name }} не подключён, форма работает в любом случае.</p>
            @elseif (! $localForm)
                <p class="muted">«Войти» ведёт сразу в {{ $name }}. Если он недоступен — <a href="{{ route('login.staff') }}" class="underline">{{ route('login.staff') }}</a>, только для сотрудников.</p>
            @endif
            <noscript><button class="btn btn-ghost !py-1.5">Сохранить</button></noscript>
        </form>
    </aside>
</div>
@endsection
