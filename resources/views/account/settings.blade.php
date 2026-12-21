{{-- A28 · Кабинет — настройки: профиль и фото, публичность, личные данные (A213), вход (TSOY ID, почта, пароль), уведомления, удаление аккаунта.
     A582: все карточки во всю ширину и одной колонкой — края ровные на любом экране, без «зубов» от колонок разной высоты.
     Порядок — от «как видят другие» к служебному: профиль → личные данные → вход → письма → удаление. --}}
@extends('layouts.app', ['title' => 'Настройки аккаунта'])

@section('content')
@php
    $ssoId = $user->identities->firstWhere('provider', \App\Support\Profile\OidcClaims::TSOY_ID);
    $ssoName = \App\Support\Sso\SsoConfig::name();
    $nameFrom = $user->fromProvider('name');
    // A583 · с TSOY ID пароль сайта можно заменить подтверждением там; $reauth — подтверждено в последние 10 минут
    $reauth = $ssoId && \App\Support\Sso\SsoReauth::fresh(request());
    $confirmUrl = fn (string $to) => route('sso.login', ['confirm' => 1, 'to' => $to]);
@endphp
<div class="space-y-6">
    @include('account._shell', ['tab' => 'settings'])

    {{-- 01 · Профиль: то, что видно у отзывов и на публичной карточке --}}
    <form id="profile" method="POST" action="{{ route('account.settings.profile') }}" enctype="multipart/form-data"
          class="card p-6 lg:p-8 space-y-6 scroll-mt-28" data-reveal
          x-data="{ preview: null, bio: @js(old('bio', $user->bio) ?? '') }">
        @csrf @method('PUT')
        <div><p class="kicker">01 / Профиль</p><h2 class="font-display font-bold text-xl mt-1">Как вас видят другие</h2></div>

        <div class="grid lg:grid-cols-[176px_1fr] gap-6 lg:gap-10">
            {{-- Фото --}}
            <div class="flex lg:flex-col items-center lg:items-start gap-4">
                <span x-show="preview" x-cloak class="avatar avatar-xl"><img :src="preview" alt=""></span>
                <span x-show="!preview">@include('partials.avatar', ['u' => $user, 'c' => 'avatar-xl'])</span>
                <div class="space-y-2 min-w-0">
                    <div class="flex flex-wrap gap-2">
                        <label class="btn btn-ghost !py-2 text-sm cursor-pointer">@include('partials.icon', ['i' => 'camera', 'c' => 'w-4 h-4']) {{ $user->avatar ? 'Заменить' : 'Загрузить' }}
                            <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="const f = $event.target.files[0]; preview = f ? URL.createObjectURL(f) : null">
                        </label>
                        @if ($user->avatar)
                            <button form="avatar-delete" class="btn btn-outline !py-2 !px-3 text-sm" title="Удалить фото" aria-label="Удалить фото">@include('partials.icon', ['i' => 'trash', 'c' => 'w-4 h-4'])</button>
                        @endif
                    </div>
                    <p class="text-xs muted">JPG, PNG или WebP до 2 МБ</p>
                    {{-- A380: фото из TSOY ID — копия, обновляется само --}}
                    @if ($user->fromProvider('avatar'))
                        <p class="text-xs muted">Из <a class="underline" href="{{ \App\Support\Sso\SsoConfig::profileUrl() }}" target="_blank" rel="noopener">{{ $ssoName }}</a>. Своё фото заменит его только здесь.</p>
                    @endif
                </div>
            </div>

            <div class="space-y-4 min-w-0">
                <div class="grid sm:grid-cols-2 gap-4">
                    <div class="field"><label for="name" class="field-head">Имя на сайте @if ($nameFrom)<span class="sso-lock" title="Пришло из {{ $ssoName }}; своё имя заменит его только здесь">@include('partials.icon', ['i' => 'shield', 'c' => 'w-3 h-3']){{ $ssoName }}</span>@endif</label>
                        <input id="name" name="name" class="input" value="{{ old('name', $user->name) }}" required minlength="2" maxlength="60" autocomplete="nickname"></div>
                    <label class="field"><span class="field-head">Адрес профиля</span>
                        <span class="flex items-center rounded-[12px] bg-[var(--card-2)] focus-within:ring-[3px] focus-within:ring-[color-mix(in_oklab,var(--text)_12%,transparent)]"><span class="pl-3.5 text-sm muted whitespace-nowrap mono">/u/</span><input name="username" class="input !bg-transparent !pl-1 mono" value="{{ old('username', $user->username) }}" required minlength="3" maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9\-]{1,38}[A-Za-z0-9]" autocapitalize="off" spellcheck="false"></span></label>
                    <div class="field"><label for="city" class="field-head">Город {{-- A213 · кто видит город и страну --}}
                        <select name="privacy[location]" class="vis" aria-label="Кто видит город и страну" x-data="{ v: @js(old('privacy.location', \App\Support\Profile\ProfileFields::visibility($user, 'location'))) }" x-model="v" :data-level="v">
                            @foreach (\App\Support\Profile\ProfileFields::LEVELS as $v => $label)<option value="{{ $v }}" @selected(old('privacy.location', \App\Support\Profile\ProfileFields::visibility($user, 'location')) === $v)>{{ $label }}</option>@endforeach
                        </select></label>
                        <input id="city" name="city" class="input" value="{{ old('city', $user->city) }}" maxlength="80" autocomplete="address-level2" placeholder="Город"></div>
                    <label class="field"><span class="field-head">Страна</span>
                        <select name="country_code" class="input">
                            <option value="">Не указана</option>
                            @foreach ($countries as $code => $label)<option value="{{ $code }}" @selected(old('country_code', $user->country_code) === $code)>{{ $label }}</option>@endforeach
                        </select></label>
                </div>
                <label class="field"><span class="flex justify-between">О себе <small class="muted font-normal tabular" x-text="bio.length + ' / 280'"></small></span>
                    <textarea name="bio" rows="3" maxlength="280" class="input" x-model="bio" placeholder="Например: держу вклады в трёх банках, слежу за ставками с 2020 года"></textarea></label>
                <label class="switch plate !px-4 !py-3"><span><b class="block">Публичный профиль</b><small class="muted">Имя у отзывов ведёт на вашу карточку. Выключите — отзывы останутся, но без ссылки.</small></span>
                    <input type="hidden" name="is_public" value="0"><input type="checkbox" name="is_public" value="1" class="sr-only" @checked(old('is_public', $user->is_public))><i></i></label>

                @if ($errors->default->any())<ul class="error space-y-1">@foreach ($errors->default->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
                <button class="btn btn-primary">Сохранить профиль</button>
            </div>
        </div>
    </form>
    <form id="avatar-delete" method="POST" action="{{ route('account.settings.avatar.destroy') }}" class="hidden">@csrf @method('DELETE')</form>

    {{-- 02 · A213 · Личные данные и их видимость --}}
    @include('account._personal')

    {{-- 03 · Вход: TSOY ID, почта и пароль этого сайта. Почта и пароль — рядом, кнопки на одной линии. --}}
    <section id="login" class="card p-6 lg:p-8 space-y-6 scroll-mt-28" data-reveal>
        <div><p class="kicker">03 / Вход</p><h2 class="font-display font-bold text-xl mt-1">Вход и почта</h2></div>

        {{-- A289 · TSOY ID: привязка аккаунта сайта к SSO --}}
        @if ($ssoId || \App\Support\Sso\SsoConfig::ready())
            <div id="sso" class="plate !px-4 !py-3 flex flex-wrap items-center gap-3 scroll-mt-28">
                <span class="icon-tile !w-9 !h-9 shrink-0">@include('partials.icon', ['i' => 'key', 'c' => 'w-4 h-4'])</span>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold">{{ $ssoName }}</p>
                    @if ($ssoId)
                        <p class="text-sm muted flex items-center gap-2"><span class="status-dot status-approved inline-block"></span> Привязан{{ $ssoId->email ? ' · '.$ssoId->email : '' }}</p>
                    @else
                        <p class="text-sm muted">Один вход для всех проектов TSOY.IN</p>
                    @endif
                </div>
                @if ($ssoId)
                    <a href="{{ \App\Support\Sso\SsoConfig::profileUrl() }}" class="btn btn-ghost !py-2 text-sm" target="_blank" rel="noopener">Открыть @include('partials.icon', ['i' => 'external', 'c' => 'w-3.5 h-3.5'])</a>
                @else
                    <a href="{{ route('sso.login', ['link' => 1]) }}" class="btn btn-primary !py-2 text-sm">Привязать</a>
                @endif
                @error('sso')<p class="error text-sm w-full">{{ $message }}</p>@enderror
            </div>
        @endif

        {{-- С TSOY ID входят через него: почта и пароль этого сайта нужны редко — свёрнуты --}}
        <details class="group" @if (! $ssoId || $reauth || $errors->email->any() || $errors->password->any()) open @endif>
            <summary class="{{ $ssoId ? 'flex' : 'hidden' }} items-center gap-2 cursor-pointer font-semibold text-sm list-none [&::-webkit-details-marker]:hidden">
                @include('partials.icon', ['i' => 'down', 'c' => 'w-4 h-4 transition group-open:rotate-180']) Почта и пароль этого сайта</summary>
            <div class="grid md:grid-cols-2 gap-4 lg:gap-6 {{ $ssoId ? 'mt-4' : '' }}">
                {{-- Почта --}}
                <form method="POST" action="{{ route('account.settings.email') }}" class="rounded-[var(--radius-sm)] border border-[var(--line)] p-5 flex flex-col gap-4">
                    @csrf @method('PUT')
                    <h3 class="font-semibold flex items-center gap-2">@include('partials.icon', ['i' => 'mail', 'c' => 'w-4 h-4 muted']) Почта</h3>
                    <label class="field"><span>Email</span><input name="email" type="email" class="input" value="{{ old('email', $user->email) }}" required autocomplete="email"></label>
                    @include('account._current-password', ['to' => '/account/settings#login'])
                    @if ($errors->email->any())<ul class="error space-y-1">@foreach ($errors->email->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
                    <button class="btn btn-ghost mt-auto">Сменить почту</button>
                </form>

                {{-- Пароль --}}
                <form method="POST" action="{{ route('account.settings.password') }}" class="rounded-[var(--radius-sm)] border border-[var(--line)] p-5 flex flex-col gap-4">
                    @csrf @method('PUT')
                    <h3 class="font-semibold flex items-center gap-2">@include('partials.icon', ['i' => 'lock', 'c' => 'w-4 h-4 muted']) Пароль</h3>
                    @include('account._current-password', ['to' => '/account/settings#login'])
                    <div class="grid sm:grid-cols-2 gap-4">
                        <label class="field"><span>Новый пароль</span><input name="password" type="password" class="input" required minlength="8" autocomplete="new-password"></label>
                        <label class="field"><span>Ещё раз</span><input name="password_confirmation" type="password" class="input" required autocomplete="new-password"></label>
                    </div>
                    @if ($errors->password->any())<ul class="error space-y-1">@foreach ($errors->password->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
                    <button class="btn btn-ghost mt-auto" title="На других устройствах потребуется войти заново">Сменить пароль</button>
                </form>
            </div>
        </details>
    </section>

    {{-- 04 · Уведомления: переключатели в ряд --}}
    <form id="notify" method="POST" action="{{ route('account.settings.notifications') }}" class="card p-6 lg:p-8 space-y-5 scroll-mt-28" data-reveal>
        @csrf @method('PUT')
        <div><p class="kicker">04 / Уведомления</p><h2 class="font-display font-bold text-xl mt-1 break-words">Письма на {{ $user->email }}</h2></div>
        <div class="grid md:grid-cols-3 gap-3">
            @foreach ($notify as $key => [$label, $hint])
                <label class="switch plate !px-4 !py-3 !items-start"><span><b class="block">{{ $label }}</b><small class="muted">{{ $hint }}</small></span>
                    <input type="checkbox" name="notify[{{ $key }}]" value="1" class="sr-only" @checked($user->wants($key))><i></i></label>
            @endforeach
        </div>
        <button class="btn btn-primary">Сохранить уведомления</button>
    </form>

    {{-- 05 · Удаление — тонкой полосой в самом низу --}}
    @if ($user->role !== 'admin')
        <form id="delete" method="POST" action="{{ route('account.destroy') }}" class="card p-6 lg:px-8 space-y-4 scroll-mt-28" data-reveal x-data="{ open: {{ $errors->delete->any() || ($reauth && request()->boolean('delete')) ? 'true' : 'false' }} }">
            @csrf @method('DELETE')
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="font-display font-bold text-lg flex items-center gap-2">@include('partials.icon', ['i' => 'trash', 'c' => 'w-5 h-5 status-rejected']) Удалить аккаунт</h2>
                    <p class="text-sm muted mt-1">Удалятся отзывы, оценки «полезно», избранное и сравнения. Вернуть нельзя.</p>
                </div>
                <button type="button" class="btn btn-outline" x-show="!open" @click="open = true">Удалить…</button>
            </div>
            <div x-show="open" x-cloak class="grid sm:grid-cols-[1fr_auto] items-end gap-4">
                <div class="space-y-3">
                    <div class="max-w-sm">@include('account._current-password', ['to' => '/account/settings?delete=1#delete'])</div>
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" class="mt-0.5 accent-[var(--bad)]"> Понимаю, что всё удалится навсегда</label>
                    @if ($errors->delete->any())<ul class="error space-y-1">@foreach ($errors->delete->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
                </div>
                <button class="btn !bg-[var(--bad)] !text-white">Удалить навсегда</button>
            </div>
        </form>
    @endif
</div>
@endsection
