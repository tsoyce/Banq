<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UserIdentity;
use App\Support\Profile\OidcClaims;
use App\Support\Settings;
use App\Support\Sso\SsoClient;
use App\Support\Sso\SsoConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Throwable;

/**
 * A288 · Админка → Сайт → Вход через TSOY ID.
 * Подключение одной ссылкой установки из карточки портала в SSO (сайт сам забирает client_id и секрет),
 * запасной путь — ввести их руками; проверка связи без единого секрета на экране. Только для роли admin.
 */
class SsoController extends Controller
{
    public function index(Request $request): View
    {
        $this->only($request);

        return view('admin.sso.index', [
            'ready' => SsoConfig::ready(),
            'issuer' => SsoConfig::issuer(),
            'clientId' => SsoConfig::clientId(),
            'name' => SsoConfig::name(),
            'owner' => SsoConfig::owner(),
            'local' => SsoConfig::localLogin(),
            'localForm' => (bool) settings('sso.local_form', true),
            'localAllowed' => SsoConfig::localAllowed(),
            'linked' => UserIdentity::where('provider', OidcClaims::TSOY_ID)->count(),
            'urls' => [
                'Адрес возврата (redirect_uri)' => SsoConfig::redirectUri(),
                'Приёмник событий (backchannel)' => SsoConfig::backchannelUri(),
                'Возврат после выхода' => SsoConfig::postLogoutUri(),
                'Манифест портала' => url('/.well-known/sso-portal.json'),
            ],
            'ticket' => (string) $request->query('ticket'),
            'checks' => session('sso_checks'),
        ]);
    }

    /** Ссылка установки (или голый билет) → реквизиты. Билет одноразовый, SSO при обмене перевыпускает секрет. */
    public function install(Request $request, SsoClient $sso, Settings $settings): RedirectResponse
    {
        $this->only($request);
        $raw = trim((string) $request->validate(['link' => ['required', 'string', 'max:2000']])['link']);
        $ticket = preg_match('~[?&]ticket=([^&\s#]+)~', $raw, $m) ? rawurldecode($m[1]) : $raw;

        try {
            $data = $sso->redeem($ticket);
        } catch (Throwable $e) {
            return back()->withErrors(['link' => 'SSO не отдал реквизиты: '.$e->getMessage()]);
        }
        // Билет на чужой портал не должен перенастроить этот сайт: сверяем издателя и адрес портала
        if (rtrim((string) ($data['issuer'] ?? ''), '/') !== SsoConfig::issuer()) {
            return back()->withErrors(['link' => 'Реквизиты выданы другим SSO: '.($data['issuer'] ?? '?')]);
        }
        $base = (string) ($data['portal']['base_url'] ?? '');
        if (parse_url($base, PHP_URL_HOST) !== $request->getHost()) {
            return back()->withErrors(['link' => "Ссылка выдана для портала {$base}, а это ".$request->getHost().'. Выдайте ссылку в карточке этого портала.']);
        }

        $settings->set([
            'sso.client_id' => (string) $data['client_id'],
            'sso.client_secret' => Crypt::encryptString((string) $data['client_secret']),
            'sso.app_name' => (string) ($data['app_name'] ?? ''),
            'sso.owner' => (array) ($data['owner'] ?? []),
        ], 'sso');
        Cache::forget(SsoClient::JWKS_CACHE);

        $note = ($data['redirect_uri'] ?? '') !== SsoConfig::redirectUri()
            ? ' В карточке портала адрес возврата другой — добавьте '.SsoConfig::redirectUri().'.' : '';

        return redirect()->route('admin.sso.index')->with('status', 'Подключено к '.SsoConfig::name().'.'.$note);
    }

    /** Ручной путь: client_id и секрет из карточки портала. Секрет проверяется у SSO до сохранения. */
    public function update(Request $request, SsoClient $sso, Settings $settings): RedirectResponse
    {
        $this->only($request);
        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:191'],
            'client_secret' => ['nullable', 'string', 'max:500'],
            'app_name' => ['nullable', 'string', 'max:40'],
            'forget' => ['nullable', 'boolean'],
        ]);
        if ($request->boolean('forget')) {
            $settings->set(['sso.client_id' => '', 'sso.client_secret' => '', 'sso.owner' => []], 'sso');

            return back()->with('status', 'Реквизиты удалены — вход через SSO скрыт.');
        }

        $secret = trim((string) ($data['client_secret'] ?? '')) ?: SsoConfig::secret();
        if ($secret === '') {
            return back()->withErrors(['client_secret' => 'Нужен секрет клиента.'])->withInput();
        }
        [$ok, $why] = $sso->probeSecret(trim($data['client_id']), $secret);
        if ($ok === false) {
            return back()->withErrors(['client_secret' => ucfirst($why).'.'])->withInput();
        }

        $settings->set([
            'sso.client_id' => trim($data['client_id']),
            'sso.client_secret' => Crypt::encryptString($secret),
            'sso.app_name' => trim((string) ($data['app_name'] ?? '')),
        ], 'sso');

        return back()->with('status', 'Сохранено'.($ok === null ? ' — но '.$why.', проверьте связь позже.' : '.'));
    }

    /** A392 · Тумблер своей формы входа и регистрации. Выключена — «Войти» сразу ведёт в SSO. */
    public function local(Request $request, Settings $settings): RedirectResponse
    {
        $this->only($request);
        $on = $request->boolean('on');
        $settings->set(['sso.local_form' => $on], 'sso');

        return back()->with('status', $on ? 'Своя форма входа включена.' : 'Вход только через '.SsoConfig::name().'.');
    }

    /** Проверка связи: издатель, ключи и часы, секрет, манифест. */
    public function check(Request $request, SsoClient $sso): RedirectResponse
    {
        $this->only($request);
        $rows = [];
        try {
            $doc = Http::timeout(8)->acceptJson()->get(SsoConfig::issuer().'/.well-known/openid-configuration');
            $ok = $doc->successful() && $doc->json('issuer') === SsoConfig::issuer();
            $rows[] = ['SSO отвечает', $ok, $ok ? SsoConfig::issuer() : 'HTTP '.$doc->status()];
        } catch (Throwable $e) {
            $rows[] = ['SSO отвечает', false, 'нет связи с '.SsoConfig::issuer()];
        }
        [$ok, $why] = $sso->checkKeys();
        $rows[] = ['Ключи подписи и часы', $ok, $why];
        if (SsoConfig::clientId() !== '' && SsoConfig::secret() !== '') {
            [$ok, $why] = $sso->probeSecret(SsoConfig::clientId(), SsoConfig::secret());
            $rows[] = ['Секрет клиента', $ok, $why];
        } else {
            $rows[] = ['Секрет клиента', false, 'не задан'];
        }
        $manifest = public_path('.well-known/sso-portal.json');
        $rows[] = ['Манифест портала', is_array(json_decode((string) @file_get_contents($manifest), true)),
            'файл на месте; если SSO его не видит — nginx отдаёт /.well-known/ сам (integration.md §10)'];

        return back()->with('sso_checks', $rows);
    }

    private function only(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin', 403);
    }
}
