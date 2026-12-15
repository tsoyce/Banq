<?php

namespace Tests\Feature;

use App\Mail\TestMessage;
use App\Support\Mail\MailSetup;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** A460–A462 · Почта из админки: сервис, ключ, тестовое письмо. */
class MailSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    public function test_without_choice_mail_stays_on_env(): void
    {
        MailSetup::apply();
        $this->assertSame('array', config('mail.default'));
        $this->assertFalse(MailSetup::ready());
    }

    public function test_resend_key_is_encrypted_and_switches_transport(): void
    {
        $this->actingAs($this->admin())->put(route('admin.mail.update'), [
            'provider' => 'resend', 'key' => 're_test_secret_1234', 'from_address' => 'no-reply@example.com', 'from_name' => 'Сайт',
        ])->assertRedirect();

        $this->assertStringNotContainsString('re_test_secret', (string) \App\Models\Setting::where('key', 'mail.key')->value('value'));
        $this->assertTrue(MailSetup::ready());

        MailSetup::apply();
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.resend.com', config('mail.mailers.smtp.host'));
        $this->assertSame('resend', config('mail.mailers.smtp.username'));
        $this->assertSame('re_test_secret_1234', config('mail.mailers.smtp.password'));
        $this->assertSame('no-reply@example.com', config('mail.from.address'));

        // Пустое поле ключа — ключ остаётся; на экране только хвост
        $this->put(route('admin.mail.update'), ['provider' => 'resend', 'key' => ''])->assertRedirect();
        $this->assertSame('re_test_secret_1234', MailSetup::key());
        $this->get(route('admin.mail.index'))->assertOk()->assertSee('••••1234')->assertDontSee('re_test_secret');
    }

    public function test_brevo_needs_login(): void
    {
        app(Settings::class)->set(['mail.provider' => 'brevo', 'mail.key' => \Illuminate\Support\Facades\Crypt::encryptString('xsmtp')], 'mail');
        $this->assertFalse(MailSetup::ready());
        app(Settings::class)->set(['mail.login' => '123@smtp-brevo.com'], 'mail');
        $this->assertTrue(MailSetup::ready());
    }

    public function test_test_message_is_sent_and_admin_only(): void
    {
        Mail::fake();
        $this->actingAs($this->admin())->post(route('admin.mail.test'), ['to' => 'me@example.com'])
            ->assertRedirect()->assertSessionHas('mail_result', fn ($r) => $r[0] === true);
        Mail::assertSent(TestMessage::class, fn ($m) => $m->hasTo('me@example.com'));

        $editor = \App\Models\User::factory()->create(['role' => 'editor']);
        $this->actingAs($editor)->get(route('admin.mail.index'))->assertForbidden();
    }
}
