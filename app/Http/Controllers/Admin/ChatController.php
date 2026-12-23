<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Chat\SupportChat;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Throwable;

/** A603 · Админка → Сайт → Чат поддержки: код вставки из Tajelo, секрет, вкл/выкл. Только admin. */
class ChatController extends Controller
{
    public function index(Request $request): View
    {
        $this->only($request);
        $c = SupportChat::config();

        return view('admin.chat.index', [
            'on' => $c['on'],
            'code' => SupportChat::code(),
            'hasSecret' => SupportChat::secret() !== '',
            'panel' => $c['src'] !== '' ? preg_replace('~public/modules/.*$~', '', $c['src']) : '',
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $this->only($request);
        $data = $request->validate([
            'code' => ['nullable', 'required_if:on,1', 'string', 'max:2000'],
            'secret' => ['nullable', 'string', 'max:200'],
            'on' => ['nullable', 'boolean'],
        ], ['code.required_if' => 'Вставьте код чата.']);
        $on = $request->boolean('on');
        $code = trim((string) ($data['code'] ?? ''));
        if ($code === '') {
            $settings->set(['chat.on' => false, 'chat.src' => '', 'chat.key' => '', 'chat.color' => '', 'chat.secret' => ''], 'chat');

            return back()->with('status', 'Чат убран с сайта.');
        }
        $parsed = SupportChat::parse($code);
        if ($parsed === null) {
            return back()->withErrors(['code' => 'Это не код чата Tajelo. Скопируйте его целиком.'])->withInput($request->only('code', 'on'));
        }
        // Секрет принадлежит одному чату: от прежнего он к новому не подойдёт
        $secret = trim((string) ($data['secret'] ?? '')) ?: ($parsed['key'] === SupportChat::config()['key'] ? null : '');
        SupportChat::save($settings, $parsed, $secret, $on);

        $problem = $on ? $this->probe($parsed, $request->getSchemeAndHttpHost()) : null;

        return $problem === null
            ? back()->with('status', $on ? 'Чат включён.' : 'Чат выключен.')
            : back()->withErrors(['code' => 'Сохранено, но '.$problem]);
    }

    /** Окно чата отвечает и разрешает показ на этом сайте? */
    private function probe(array $parsed, string $origin): ?string
    {
        try {
            $res = Http::timeout(6)->withOptions(['allow_redirects' => false])->get(SupportChat::windowUrl($parsed['src'], $parsed['key']));
        } catch (Throwable) {
            return 'Tajelo не ответил. Проверьте чат на сайте.';
        }
        if (! $res->successful()) {
            return 'Tajelo не нашёл этот чат или он выключен.';
        }
        $allowed = preg_match('/frame-ancestors([^;]*)/', $res->header('Content-Security-Policy'), $m) ? preg_split('/\s+/', trim($m[1])) : [];
        $host = (string) parse_url($origin, PHP_URL_HOST);
        foreach ($allowed as $source) {
            $at = strpos($source, '*.');
            if ($source === $origin || ($at !== false && str_starts_with($origin, substr($source, 0, $at)) && str_ends_with($host, substr($source, $at + 1)))) {
                return null;
            }
        }

        return 'в Tajelo у чата нет адреса '.$origin.'. Добавьте его в список сайтов.';
    }

    private function only(Request $request): void
    {
        abort_unless($request->user()->role === 'admin', 403);
    }
}
