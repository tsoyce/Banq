<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserIdentity;
use App\Support\Chat\SupportChat;
use App\Support\Profile\OidcClaims;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A603 · Чат поддержки: код вставки, кнопка на витрине, билет вошедшего. */
class SupportChatTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = '0123456789abcdef01';

    private const SRC = 'https://chat.example/public/modules/sitechat/chat.js';

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    private function code(string $src = self::SRC, string $key = self::KEY): string
    {
        return '<script src="'.$src.'" data-chat="'.$key.'" data-color="#7C4DFF" onload="alert(1)" defer></script>';
    }

    private function window(string $sources): void
    {
        Http::fake(['chat.example/c/*' => Http::response('', 200, ['Content-Security-Policy' => "default-src 'none'; frame-ancestors 'self' $sources"])]);
    }

    private function connect(): void
    {
        SupportChat::save(app(Settings::class), SupportChat::parse($this->code()), 'top-secret', true);
    }

    public function test_admin_pastes_the_code_and_the_button_appears(): void
    {
        $this->get('/')->assertOk()->assertDontSee('data-chat=', false);

        $this->window('http://localhost');
        $this->actingAs($this->admin());
        $this->get(route('admin.chat.index'))->assertOk()->assertSee('Чат поддержки');
        $this->put(route('admin.chat.update'), ['on' => 1, 'code' => $this->code(), 'secret' => 'top-secret'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Чат включён.');
        $this->assertNotSame('top-secret', settings('chat.secret'));
        $this->assertSame('top-secret', SupportChat::secret());
        $this->get(route('admin.chat.index'))->assertDontSee('top-secret');

        $this->get('/')->assertSee('data-chat="'.self::KEY.'" data-color="#7c4dff" data-visitor-url="/chat/ticket"', false)->assertDontSee('alert(1)', false);

        // Без нового секрета прежний остаётся, у другого чата — нет
        $this->put(route('admin.chat.update'), ['on' => 1, 'code' => $this->code()]);
        $this->assertSame('top-secret', SupportChat::secret());
        $this->put(route('admin.chat.update'), ['on' => 1, 'code' => $this->code(self::SRC, 'ffffffffffffffffff')]);
        $this->assertSame('', SupportChat::secret());

        $this->put(route('admin.chat.update'), ['code' => $this->code()]);
        $this->get('/')->assertDontSee('data-chat=', false);
    }

    public function test_guest_page_offers_tsoy_id_and_follows_the_switch(): void
    {
        config(['sso.issuer' => 'https://id.test.local', 'banq.page_cache.ttl' => 60]);
        app(Settings::class)->set(['sso.client_id' => 'banq', 'sso.client_secret' => Crypt::encryptString('s')], 'sso');
        $this->get('/')->assertDontSee('data-chat=', false);
        $this->connect();
        $this->get('/')->assertSee('data-login="/sso/login"', false)->assertDontSee('data-visitor-url', false);
        app(Settings::class)->set(['chat.on' => false], 'chat');
        $this->get('/')->assertDontSee('data-chat=', false);
    }

    public function test_only_the_window_of_the_chat_gets_the_camera(): void
    {
        $this->get('/')->assertHeader('Permissions-Policy', 'camera=(), microphone=(), display-capture=(), geolocation=()');
        $this->connect();
        $allow = '(self "https://chat.example")';
        $this->get('/')->assertHeader('Permissions-Policy', "camera=$allow, microphone=$allow, display-capture=$allow, geolocation=()");
    }

    public function test_only_the_code_of_a_chat_is_taken(): void
    {
        foreach (['<script>alert(1)</script>', $this->code('http://chat.example/public/modules/sitechat/chat.js'), $this->code('https://evil.example/x.js'), $this->code(self::SRC, 'x"y')] as $bad) {
            $this->assertNull(SupportChat::parse($bad), $bad);
        }
        $this->actingAs($this->admin());
        $this->put(route('admin.chat.update'), ['on' => 1, 'code' => 'привет'])->assertSessionHasErrors('code');
        $this->put(route('admin.chat.update'), ['on' => 1, 'code' => ''])->assertSessionHasErrors('code');
        $this->assertFalse(SupportChat::shown());
    }

    public function test_admin_is_told_when_the_chat_does_not_know_this_site(): void
    {
        $this->actingAs($this->admin());
        $this->window('https://other.example');
        $this->put(route('admin.chat.update'), ['on' => 1, 'code' => $this->code()])->assertSessionHasErrors('code');
        $this->assertStringContainsString('нет адреса http://localhost', session('errors')->first('code'));
    }

    public function test_ticket_names_a_tsoy_id_person_and_nobody_else(): void
    {
        $user = User::factory()->create(['name' => 'Иван', 'email' => 'ivan@example.com', 'username' => 'ivan', 'avatar' => 'media/ivan.webp', 'is_public' => true]);
        UserIdentity::create(['user_id' => $user->id, 'provider' => OidcClaims::TSOY_ID, 'subject' => '42']);
        $this->actingAs($user)->get('/chat/ticket')->assertNoContent();

        $this->connect();
        $res = $this->get('/chat/ticket')->assertOk();
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        [$head, $body, $sign] = explode('.', $res->json('ticket'));
        $this->assertSame(rtrim(strtr(base64_encode(hash_hmac('sha256', "$head.$body", 'top-secret', true)), '+/', '-_'), '='), $sign);
        $claims = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        $this->assertSame([self::KEY, '42', 'Иван', 'ivan@example.com'], [$claims['aud'], $claims['sub'], $claims['name'], $claims['email']]);
        $this->assertSame(['ivan', asset('media/ivan.webp'), route('profile.show', 'ivan')], [$claims['username'], $claims['picture'], $claims['profile']]);
        $this->assertEqualsWithDelta(time() + 300, $claims['exp'], 5);

        // Закрытую страницу человека чату не называем
        $user->update(['is_public' => false]);
        $body = explode('.', $this->get('/chat/ticket')->json('ticket'))[1];
        $this->assertSame('', json_decode(base64_decode(strtr($body, '-_', '+/')), true)['profile']);

        $this->actingAs(User::factory()->create())->get('/chat/ticket')->assertNoContent();
        auth()->logout();
        $this->get('/chat/ticket')->assertNoContent();
    }

    public function test_only_admin_edits(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'editor']));
        $this->get(route('admin.chat.index'))->assertForbidden();
        $this->put(route('admin.chat.update'), ['on' => 1])->assertForbidden();
    }
}
