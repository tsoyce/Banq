<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Sso\SsoConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** A09 · Вход/выход. Регистрация — RegisterController (A18). Вход через TSOY ID — SsoController (A285). */
class LoginController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        // A18 · ?to=/banks/kaspi#review-form — вернуть туда после входа (только относительные пути)
        $to = (string) $request->query('to');
        if (str_starts_with($to, '/') && ! str_starts_with($to, '//')) {
            $request->session()->put('url.intended', url($to));
        }
        // A287 · Запасной вход выключен в .env — формы пароля нет, сразу к TSOY ID
        if (! SsoConfig::localLogin() && ! $request->session()->has('errors')) {
            return redirect()->route('sso.login');
        }

        return view('auth.login', ['sso' => SsoConfig::ready(), 'ssoName' => SsoConfig::name(), 'local' => SsoConfig::localLogin()]);
    }

    public function login(Request $request): RedirectResponse
    {
        abort_unless(SsoConfig::localLogin(), 404);

        return $this->attempt($request, staffOnly: false);
    }

    /**
     * A392 · Аварийный вход /login/staff: форма выключена в админке, а SSO лежит — сотрудник входит паролем.
     * Ссылок на него нет; закрывается вместе с запасным входом в .env (SSO_LOCAL_LOGIN=false).
     */
    public function showStaff(): View|RedirectResponse
    {
        abort_unless(SsoConfig::localAllowed(), 404);
        if (SsoConfig::localLogin()) {
            return redirect()->route('login');
        }

        return view('auth.login', ['sso' => SsoConfig::ready(), 'ssoName' => SsoConfig::name(), 'local' => true, 'staff' => true]);
    }

    public function loginStaff(Request $request): RedirectResponse
    {
        abort_unless(SsoConfig::localAllowed(), 404);

        return $this->attempt($request, staffOnly: true);
    }

    private function attempt(Request $request, bool $staffOnly): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $key = Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Слишком много попыток. Подожди '.RateLimiter::availableIn($key).' сек.']);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Неверный email или пароль.']);
        }

        // A286 · SSO закрыл доступ — пароль его не открывает
        if ($request->user()->disabled_at) {
            Auth::logout();
            throw ValidationException::withMessages(['email' => 'Доступ к аккаунту закрыт.']);
        }
        if ($staffOnly && ! $request->user()->isStaff()) {
            Auth::logout();
            throw ValidationException::withMessages(['email' => 'Этот вход только для сотрудников.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        // A18 · сотрудники — в админку, посетители — обратно на сайт
        return redirect()->intended($request->user()->worksInAdmin() ? \App\Support\StaffAccess::home($request->user()) : route('account.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        // A287 · Вошёл через TSOY ID — выйти и там: SSO спросит «только здесь или везде» и вернёт на главную
        $sso = (array) $request->session()->get('sso', []);
        DB::table('sso_sessions')->where('session_id', $request->session()->getId())->delete();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (! empty($sso['id_token']) && SsoConfig::ready()) {
            return redirect()->away(SsoConfig::issuer().'/logout?'.http_build_query([
                'id_token_hint' => $sso['id_token'], 'post_logout_redirect_uri' => SsoConfig::postLogoutUri(),
            ]));
        }

        return redirect('/');
    }
}
