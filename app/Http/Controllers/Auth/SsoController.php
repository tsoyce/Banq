<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Sso\SsoClient;
use App\Support\Sso\SsoConfig;
use App\Support\Sso\SsoEvents;
use App\Support\Sso\SsoReauth;
use App\Support\Sso\SsoUsers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * A285 · Вход через TSOY ID: Authorization Code + PKCE (integration.md §3), приём событий (§5).
 * /sso/login — старт (и привязка из кабинета: ?link=1; подтверждение вместо пароля: ?confirm=1, A583),
 * /sso/callback — возврат, /sso/backchannel — события.
 */
class SsoController extends Controller
{
    public function start(Request $request, SsoClient $sso): RedirectResponse|JsonResponse
    {
        if (! SsoConfig::ready()) {
            return redirect()->route('login')->withErrors(['email' => 'Вход через '.SsoConfig::name().' ещё не настроен.']);
        }
        $linking = $request->boolean('link') && $request->user();
        $confirming = $request->boolean('confirm') && $request->user(); // A583
        if ($request->user() && ! $linking && ! $confirming) {
            return redirect()->route('account.index');
        }
        if ($confirming && ! SsoReauth::linked($request->user())) {
            return redirect()->route('account.settings')->withErrors(['sso' => 'Сначала привяжите '.SsoConfig::name().'.']);
        }

        // A601 · окно входа (sso.js) шлёт POST: to — из ссылки, back — страница, где человек был
        $back = $request->isMethod('post') ? (string) $request->input('back') : '';
        $to = (string) ($request->input('to') ?: (preg_match('~^/(login|register)\b~', $back) ? '' : $back)); // на страницу входа вошедшего не возвращаем
        $to = str_starts_with($to, '/') && ! str_starts_with($to, '//') ? $to : null;
        if ($to && ! $confirming) {
            $request->session()->put('url.intended', url($to));
        }

        $flow = ['state' => Str::random(40), 'nonce' => Str::random(40), 'verifier' => Str::random(64),
            'link' => $linking ? $request->user()->id : null,
            'confirm' => $confirming ? $request->user()->id : null, 'to' => $confirming ? $to : null, 'at' => now()->getTimestamp()];
        $request->session()->put('sso.flow', $flow);
        // max_age=0 — TSOY ID переспрашивает вход прямо сейчас, даже если человек уже вошёл там
        $url = $sso->authorizeUrl($flow['state'], $flow['nonce'], $flow['verifier'], $confirming ? ['max_age' => '0'] : []);

        // sso.js (вход окном поверх сайта) спрашивает адрес, а не идёт по редиректу
        if ($request->header('X-Requested-With') === 'sso.js') {
            return response()->json(['authorize_url' => $url]);
        }

        return redirect()->away($url);
    }

    public function callback(Request $request, SsoClient $sso): RedirectResponse
    {
        $flow = (array) $request->session()->pull('sso.flow', []);
        $fail = fn (string $msg) => (($flow['link'] ?? null) || ($flow['confirm'] ?? null))
            ? redirect()->route('account.settings')->withErrors(['sso' => $msg])
            : redirect()->route('login')->withErrors(['email' => $msg]);

        if ($request->filled('error')) {
            return $fail($request->query('error') === 'access_denied'
                ? 'Вход отменён или доступ к сайту ещё не открыт.'
                : 'Вход не завершён: '.Str::limit((string) $request->query('error_description', $request->query('error')), 120));
        }
        // state одноразовый: F5 или «назад» на этой странице — не взлом, а повод войти заново
        if (! $flow || ! hash_equals((string) $flow['state'], (string) $request->query('state'))) {
            return $fail('Ссылка входа устарела — войдите ещё раз.');
        }
        if ($request->filled('iss') && $request->query('iss') !== SsoConfig::issuer()) {
            return $fail('Ответ пришёл не от '.SsoConfig::name().'.');
        }

        if ($flow['confirm'] ?? null) {
            return $this->confirm($request, $sso, $flow, $fail);
        }

        try {
            $result = $sso->exchange((string) $request->query('code'), (string) $flow['verifier'], (string) $flow['nonce']);
            $linking = $flow['link'] ? $request->user() : null;
            if ($flow['link'] && (! $linking || $linking->id !== $flow['link'])) {
                return $fail('Сессия сменилась — привяжите ещё раз.');
            }
            $user = DB::transaction(function () use ($result, $linking) {
                $user = SsoUsers::resolve($result['claims'], $linking);
                SsoUsers::sync($user, $result['claims']);

                return $user;
            });
        } catch (Throwable $e) {
            Log::warning('sso: вход не завершён', ['error' => $e->getMessage()]);

            return $fail('Вход не завершён: '.$e->getMessage());
        }

        if ($linking) {
            return redirect()->route('account.settings')->with('status', SsoConfig::name().' привязан');
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $claims = $result['claims'];
        $request->session()->put('sso', ['id_token' => $result['id_token'], 'sid' => (string) ($claims['sid'] ?? '')]);
        DB::table('sso_sessions')->updateOrInsert(['session_id' => $request->session()->getId()], [
            'user_id' => $user->id, 'subject' => (string) $claims['sub'], 'sid' => ($claims['sid'] ?? null) ?: null,
            'revoked_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return redirect()->intended($user->worksInAdmin() ? \App\Support\StaffAccess::home($user) : route('account.index'));
    }

    /**
     * A583 · Возврат после подтверждения: тот же человек (sub привязанной записи) и вход свежий (auth_time не раньше старта).
     * Профиль здесь не трогаем — это не вход, а «да, это я».
     */
    private function confirm(Request $request, SsoClient $sso, array $flow, \Closure $fail): RedirectResponse
    {
        $user = $request->user();
        if (! $user || $user->id !== $flow['confirm']) {
            return $fail('Сессия сменилась — подтвердите ещё раз.');
        }
        try {
            $claims = $sso->exchange((string) $request->query('code'), (string) $flow['verifier'], (string) $flow['nonce'])['claims'];
        } catch (Throwable $e) {
            Log::warning('sso: подтверждение не завершено', ['error' => $e->getMessage()]);

            return $fail('Подтверждение не завершено: '.$e->getMessage());
        }
        $mine = $user->identities()->where('provider', \App\Support\Profile\OidcClaims::TSOY_ID)->where('subject', (string) ($claims['sub'] ?? ''))->exists();
        if (! $mine) {
            return $fail('Это другой аккаунт '.SsoConfig::name().'.');
        }
        if ((int) ($claims['auth_time'] ?? 0) < (int) $flow['at'] - 60) {
            return $fail(SsoConfig::name().' не переспросил вход — попробуйте ещё раз.');
        }
        SsoReauth::mark($request);

        return redirect($flow['to'] ?: route('account.settings').'#login')->with('status', 'Подтверждено через '.SsoConfig::name());
    }

    /** POST от сервера SSO: event_token (JWT). Ответ — 200 быстро, без редиректов и cookie. */
    public function backchannel(Request $request, SsoClient $sso): Response
    {
        $jwt = (string) ($request->input('event_token') ?: $request->input('logout_token'));
        try {
            $token = $sso->verify($jwt);
        } catch (Throwable $e) {
            Log::notice('sso: событие отклонено', ['error' => $e->getMessage()]);

            return response('bad token', 400);
        }
        SsoEvents::handle($token);

        return response('ok', 200);
    }
}
