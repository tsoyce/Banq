<!DOCTYPE html>
<html lang="ru" data-theme="{{ settings('theme.default', 'light') }}">
<head>@include('partials.head', ['title' => 'Вход'])</head>
<body class="min-h-dvh grid place-items-center px-4">
@include('partials.backdrop')
<div class="glass glow-edge w-full max-w-sm p-8 space-y-5">
    @include('partials.logo')
    <h1 class="font-display font-bold text-2xl">{{ ($staff ?? false) ? 'Вход для сотрудников' : 'Вход' }}</h1>
    {{-- A287 · Вход через TSOY ID — первым; форма пароля — запасная, пока она не выключена в .env --}}
    @if ($sso)
        <a href="{{ route('sso.login') }}" class="btn btn-primary w-full" data-sso-login>@include('partials.icon', ['i' => 'user', 'c' => 'w-4 h-4']) Войти через {{ $ssoName }}</a>
        <p class="text-center"><tsoy-badge kind="powered-id" lang="en"></tsoy-badge></p>{{-- A406 --}}
    @endif
    @if ($sso && $local)
        <p class="text-xs muted text-center">или по паролю</p>
    @endif
    @if (! $local)
        @error('email')<p class="error">{{ $message }}</p>@enderror
    @endif
    @if ($local)
    <form method="POST" action="{{ ($staff ?? false) ? url('/login/staff') : url('/login') }}" class="space-y-5">
        @csrf
        <label class="field"><span>Email</span><input name="email" type="email" class="input" value="{{ old('email') }}" required @unless ($sso) autofocus @endunless></label>
        <label class="field"><span>Пароль</span><input name="password" type="password" class="input" required></label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" value="1" class="accent-[var(--ink)]"> Запомнить меня</label>
        @error('email')<p class="error">{{ $message }}</p>@enderror
        <button class="btn {{ $sso ? 'btn-ghost' : 'btn-primary' }} w-full">Войти</button>
        {{-- A18 --}}
        @unless ($staff ?? false)
        <p class="text-sm muted text-center">Нет аккаунта? <a href="{{ route('register') }}" class="font-semibold text-[var(--text)] underline">Регистрация</a></p>
        @endunless
    </form>
    @endif
</div>
</body>
</html>
