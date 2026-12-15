<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\TestMessage;
use App\Support\Mail\MailSetup;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * A461 · Админка → Сайт → Почта: сервис рассылки, ключ, обратный адрес и тестовое письмо.
 * Ключ на экран не выводится — только хвост. Только для роли admin.
 */
class MailController extends Controller
{
    public function index(Request $request): View
    {
        $this->only($request);

        return view('admin.mail.index', [
            'providers' => MailSetup::PROVIDERS,
            'provider' => MailSetup::provider(),
            'ready' => MailSetup::ready(),
            'via' => MailSetup::describe(),
            'masked' => MailSetup::maskedKey(),
            'from' => (string) config('mail.from.address'),
            'fromName' => (string) config('mail.from.name'),
            'result' => session('mail_result'),
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $this->only($request);
        $data = $request->validate([
            'provider' => ['nullable', Rule::in(array_keys(MailSetup::PROVIDERS))],
            'key' => ['nullable', 'string', 'max:500'],
            'login' => ['nullable', 'string', 'max:191'],
            'host' => ['nullable', 'string', 'max:191', 'regex:/^[a-z0-9.-]+$/i'],
            'port' => ['nullable', 'integer', Rule::in([25, 465, 587, 2465, 2587])],
            'from_address' => ['nullable', 'email', 'max:191'],
            'from_name' => ['nullable', 'string', 'max:80'],
        ]);
        $values = [
            'mail.provider' => (string) ($data['provider'] ?? ''),
            'mail.login' => trim((string) ($data['login'] ?? '')),
            'mail.host' => trim((string) ($data['host'] ?? '')),
            'mail.port' => $data['port'] ?? null,
            'mail.from_address' => trim((string) ($data['from_address'] ?? '')),
            'mail.from_name' => trim((string) ($data['from_name'] ?? '')),
        ];
        // Пустое поле ключа — ключ не меняется (на экране его нет)
        $key = trim((string) ($data['key'] ?? ''));
        if ($key !== '') {
            $values['mail.key'] = Crypt::encryptString($key);
        }
        if ($values['mail.provider'] === '') {
            $values['mail.key'] = '';
        }
        $settings->set($values, 'mail');

        return back()->with('status', 'Сохранено.'.(MailSetup::provider() !== '' && ! MailSetup::ready() ? ' Не хватает ключа или логина — письма пока идут по .env.' : ''));
    }

    public function test(Request $request): RedirectResponse
    {
        $this->only($request);
        $to = $request->validate(['to' => ['required', 'email', 'max:191']])['to'];
        MailSetup::reload();
        $via = MailSetup::describe();
        try {
            Mail::to($to)->send(new TestMessage($via));
            $result = [true, "Отправлено на {$to} через {$via}. Проверьте ящик и «Спам»."];
        } catch (Throwable $e) {
            $result = [false, 'Не ушло: '.mb_strimwidth(trim($e->getMessage()), 0, 400, '…')];
        }

        return back()->with('mail_result', $result)->withInput();
    }

    private function only(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin', 403);
    }
}
