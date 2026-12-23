<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserIdentity;
use App\Support\Settings;
use App\Support\Sso\SsoClient;
use App\Support\Sso\SsoConfig;
use App\Support\Sso\SsoUsers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** A280–A289 · Вход через TSOY ID: лестница сопоставления, роли, проверки токена, события SSO, запасной вход, установка. */
class SsoTest extends TestCase
{
    use RefreshDatabase;

    private const ISSUER = 'https://id.test.local';

    private \OpenSSLAsymmetricKey $key;

    /** Что SSO положит в следующий id_token. */
    private array $claims = [];

    private string $nonce = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        config(['sso.issuer' => self::ISSUER, 'sso.local_login' => true]);
        $this->key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->connect();
        $this->fakeSso();
    }

    private function connect(string $clientId = 'banq'): void
    {
        app(Settings::class)->set(['sso.client_id' => $clientId, 'sso.client_secret' => Crypt::encryptString('s3cret')], 'sso');
    }

    private function jwt(array $claims, string $kid = 'k1'): string
    {
        $b = fn ($v) => SsoClient::b64url(json_encode($v));
        $head = $b(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $kid]).'.'.$b($claims);
        openssl_sign($head, $sig, $this->key, OPENSSL_ALGO_SHA256);

        return $head.'.'.SsoClient::b64url($sig);
    }

    private function fakeSso(): void
    {
        $d = openssl_pkey_get_details($this->key)['rsa'];
        Http::fake([
            self::ISSUER.'/jwks.json' => Http::response(['keys' => [[
                'kty' => 'RSA', 'kid' => 'k1', 'alg' => 'RS256', 'use' => 'sig', 'n' => SsoClient::b64url($d['n']), 'e' => SsoClient::b64url($d['e']),
            ]]]),
            self::ISSUER.'/token' => function ($request) {
                if ($request['code'] === 'banq-probe') {
                    return Http::response(['error' => $request['client_secret'] === 's3cret' ? 'invalid_grant' : 'invalid_client'], 400);
                }

                return Http::response(['access_token' => 'at', 'token_type' => 'Bearer', 'id_token' => $this->jwt($this->claims + [
                    'iss' => self::ISSUER, 'aud' => 'banq', 'exp' => time() + 300, 'iat' => time(), 'nonce' => $this->nonce,
                ])]);
            },
            self::ISSUER.'/userinfo' => Http::response([], 401),
        ]);
    }

    /** Дальше ходить с cookie сессии, открытой входом через SSO (тестовый клиент сам cookie не хранит). */
    private function keepSession(): void
    {
        $this->withCookie(config('session.cookie'), (string) DB::table('sso_sessions')->latest('created_at')->value('session_id'));
    }

    /** state текущего входа; nonce запоминаем — сессия отдаст его сайту и забудет. */
    private function state(): string
    {
        $this->nonce = (string) session('sso.flow.nonce');

        return (string) session('sso.flow.state');
    }

    /** Старт входа → state из сессии → возврат с кодом. */
    private function signIn(array $claims, array $query = []): TestResponse
    {
        $this->claims = $claims + ['sid' => 'sid-1'];
        $this->get('/sso/login')->assertRedirectContains(self::ISSUER.'/authorize?');

        return $this->get('/sso/callback?'.http_build_query($query + ['code' => 'c1', 'state' => $this->state(), 'iss' => self::ISSUER]));
    }

    public function test_new_person_gets_an_account_bound_to_sub(): void
    {
        $this->signIn(['sub' => 'u-1', 'email' => 'anna@example.com', 'email_verified' => true, 'name' => 'Анна', 'family_name' => 'Ким'])
            ->assertRedirect(route('account.index'));

        $user = User::where('email', 'anna@example.com')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Ким', $user->family_name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame($user->id, UserIdentity::where('subject', 'u-1')->sole()->user_id);
        $this->assertDatabaseHas('sso_sessions', ['user_id' => $user->id, 'subject' => 'u-1', 'sid' => 'sid-1']);

        // Второй вход — по sub, даже если почта в SSO сменилась
        auth()->logout();
        $this->signIn(['sub' => 'u-1', 'email' => 'new@example.com', 'email_verified' => true]);
        $this->assertSame(1, User::count());
        $this->assertAuthenticatedAs($user);
    }

    public function test_existing_account_links_only_by_verified_email(): void
    {
        $old = User::factory()->create(['email' => 'Old@Example.com', 'role' => 'user']);

        $this->signIn(['sub' => 'u-2', 'email' => 'old@example.com', 'email_verified' => false]);
        $this->assertFalse($old->identities()->exists());
        $this->assertNull(User::latest('id')->first()->email); // чужая неподтверждённая почта новой записи не достаётся

        auth()->logout();
        $this->signIn(['sub' => 'u-3', 'email' => 'old@example.com', 'email_verified' => true]);
        $this->assertAuthenticatedAs($old);
        $this->assertSame('u-3', $old->identities()->sole()->subject);
    }

    /** A586 · Почта на сайте не подтверждена: при привязке TSOY ID пароль сайта перестаёт работать. */
    public function test_password_set_before_linking_stops_working(): void
    {
        $make = fn (string $email, array $more = []) => User::factory()->unverified()->create($more + ['email' => $email, 'role' => 'user', 'password' => 'site-pass-0']);
        $claims = fn (string $sub, string $email) => ['sub' => $sub, 'email' => $email, 'email_verified' => true, 'roles' => ['editor'], 'access_level' => 60];

        $reader = $make('reader@example.com', ['remember_token' => 'old-token']);
        $this->signIn($claims('u-50', 'reader@example.com'));
        $this->assertAuthenticatedAs($reader);
        $reader->refresh();
        $this->assertSame('editor', $reader->role);
        $this->assertFalse(Hash::check('site-pass-0', $reader->password));
        $this->assertNotSame('old-token', $reader->remember_token);
        $this->assertNotNull($reader->email_verified_at);
        auth()->logout();
        $this->post('/login', ['email' => 'reader@example.com', 'password' => 'site-pass-0'])->assertSessionHasErrors('email');

        // подтверждённая почта и сотрудник с ролью, выданной на сайте, пароль сохраняют
        foreach (['own@example.com' => ['email_verified_at' => now()], 'staff@example.com' => ['role' => 'admin']] as $email => $more) {
            $u = $make($email, $more);
            $this->signIn($claims('sub-'.$email, $email));
            $this->assertAuthenticatedAs($u);
            $this->assertTrue(Hash::check('site-pass-0', $u->fresh()->password), $email);
            auth()->logout();
        }
    }

    /** A586 · Уже привязанные записи: миграция меняет пароль только тем, кто завёл запись до TSOY ID и не сотрудник по решению сайта. */
    public function test_migration_resets_passwords_of_already_linked_accounts(): void
    {
        $make = function (string $sub, array $more, int $daysBefore) {
            $u = User::factory()->create(['password' => 'site-pass-1', 'created_at' => now()->subDays($daysBefore)]);
            $u->forceFill($more)->save();
            $u->identities()->create(['provider' => 'tsoy-id', 'subject' => $sub]);

            return $u;
        };
        $kept = fn (User $u) => Hash::check('site-pass-1', $u->fresh()->password);
        $reader = $make('m-1', ['role' => 'user'], 5);
        $bySso = $make('m-2', ['role' => 'admin', 'claim_sources' => ['role' => 'tsoy-id']], 5);
        $owner = $make('m-3', ['role' => 'admin'], 5);
        $born = $make('m-4', ['role' => 'user'], 0);
        $alone = User::factory()->create(['password' => 'site-pass-1', 'created_at' => now()->subDays(5)]);

        (require database_path('migrations/2026_12_22_010000_reset_passwords_of_accounts_claimed_by_sso.php'))->up();

        $this->assertSame([false, false, true, true, true], array_map($kept, [$reader, $bySso, $owner, $born, $alone]));
    }

    public function test_person_without_email_is_created(): void
    {
        $this->signIn(['sub' => 'u-4', 'preferred_username' => 'ivanov']);
        auth()->logout();
        $this->signIn(['sub' => 'u-5', 'preferred_username' => 'petrov']);
        $this->assertSame(['ivanov', 'petrov'], User::whereNull('email')->orderBy('id')->pluck('name')->all());
    }

    public function test_forged_state_nonce_issuer_and_audience_are_rejected(): void
    {
        $this->claims = ['sub' => 'u-6'];
        $this->get('/sso/login');
        $this->get('/sso/callback?code=c&state=forged')->assertRedirect(route('login'));
        $this->assertGuest();

        $this->get('/sso/login');
        $this->get('/sso/callback?code=c&iss=https://evil.example&state='.$this->state())->assertRedirect(route('login'));

        $this->signIn(['sub' => 'u-6', 'nonce' => 'other']);
        $this->assertGuest();

        $this->signIn(['sub' => 'u-6', 'aud' => 'someone-else']);
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_roles_come_from_sso_but_hand_given_role_is_not_taken_away(): void
    {
        $this->signIn(['sub' => 'u-7', 'email' => 'ed@example.com', 'email_verified' => true, 'roles' => [], 'access_level' => 60]);
        $ed = User::where('email', 'ed@example.com')->sole();
        $this->assertSame('editor', $ed->role);

        // SSO забрал права — роль, которую выдал SSO, снимается
        auth()->logout();
        $this->signIn(['sub' => 'u-7', 'roles' => ['user'], 'access_level' => 20]);
        $this->assertSame('user', $ed->fresh()->role);

        // Админ сайта, назначенный руками, входит через SSO без карты ролей — и остаётся админом
        $owner = User::factory()->create(['email' => 'owner@example.com', 'role' => 'admin']);
        auth()->logout();
        $this->signIn(['sub' => 'u-8', 'email' => 'owner@example.com', 'email_verified' => true, 'roles' => [], 'access_level' => 20])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertSame('admin', $owner->fresh()->role);

        // Карта ролей заведена: наш слаг admin
        auth()->logout();
        $this->signIn(['sub' => 'u-9', 'roles' => ['admin'], 'access_level' => 20]);
        $this->assertSame('admin', User::latest('id')->first()->role);

        // Без scope roles права не трогаем вовсе
        $this->assertNull(SsoUsers::roleFromClaims(['sub' => 'x']));
    }

    public function test_linking_from_account_settings(): void
    {
        $me = User::factory()->create(['email' => 'me@example.com', 'role' => 'user']);
        $this->actingAs($me)->get('/account/settings')->assertSee('Привязать');

        $this->claims = ['sub' => 'u-10', 'email' => 'other@example.com', 'email_verified' => false];
        $this->get('/sso/login?link=1');
        $this->get('/sso/callback?code=c&state='.$this->state())->assertRedirect(route('account.settings'));
        $this->assertSame('u-10', $me->identities()->sole()->subject);
        $this->get('/account/settings')->assertSee('Привязан');

        // Тот же TSOY ID к другому аккаунту не привязать
        $other = User::factory()->create(['role' => 'user']);
        $this->actingAs($other)->get('/sso/login?link=1');
        $this->get('/sso/callback?code=c&state='.$this->state())->assertSessionHasErrors('sso');
        $this->assertFalse($other->identities()->exists());
    }

    /** A583 · без пароля сайта: подтверждение через TSOY ID (max_age=0, свежий auth_time, тот же sub) — почта, пароль и удаление. */
    public function test_confirm_through_tsoy_id_instead_of_site_password(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // вход, почта и пароль делят счётчик
        $me = User::factory()->create(['email' => 'me@example.com', 'role' => 'user', 'password' => Str::random(40)]);
        $me->identities()->create(['provider' => 'tsoy-id', 'subject' => 'u-20', 'email' => 'me@example.com']);
        $this->actingAs($me)->get('/account/settings')->assertSee('Нет пароля? Через');

        // Без подтверждения пароль сайта нужен
        $this->put('/account/settings/email', ['email' => 'new@example.com'])->assertSessionHasErrorsIn('email', 'current_password');

        // Чужой TSOY ID не подтверждает
        $this->claims = ['sub' => 'u-99', 'auth_time' => time()];
        $this->get('/sso/login?confirm=1&to=/account/settings%23login')->assertRedirectContains('max_age=0');
        $this->get('/sso/callback?code=c&state='.$this->state())->assertSessionHasErrors('sso');
        $this->put('/account/settings/email', ['email' => 'new@example.com'])->assertSessionHasErrorsIn('email', 'current_password');

        // Старый вход (сервер не переспросил) не подтверждает
        $this->claims = ['sub' => 'u-20', 'auth_time' => time() - 3600];
        $this->get('/sso/login?confirm=1');
        $this->get('/sso/callback?code=c&state='.$this->state())->assertSessionHasErrors('sso');

        // Свежий вход тем же человеком — десять минут без пароля
        $this->claims = ['sub' => 'u-20', 'auth_time' => time()];
        $this->get('/sso/login?confirm=1&to=/account/settings%23login');
        $this->get('/sso/callback?code=c&state='.$this->state())->assertRedirect('/account/settings#login');
        $this->get('/account/settings')->assertSee('Подтверждено через')->assertDontSee('Нет пароля? Через');
        $this->put('/account/settings/email', ['email' => 'new@example.com'])->assertSessionHasNoErrors();
        $this->assertSame('new@example.com', $me->refresh()->email);
        $this->put('/account/settings/password', ['password' => 'newsecret1', 'password_confirmation' => 'newsecret1'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('newsecret1', $me->refresh()->password));

        $this->travel(11)->minutes();
        $this->delete('/account', ['confirm' => '1'])->assertSessionHasErrorsIn('delete', 'current_password');
        $this->travelBack();
        $this->delete('/account', ['confirm' => '1'])->assertRedirect('/');
        $this->assertModelMissing($me);
    }

    /** A583 · подтверждать нечем, пока TSOY ID не привязан; гостя confirm ведёт в обычный вход. */
    public function test_confirm_needs_linked_tsoy_id(): void
    {
        $me = User::factory()->create(['role' => 'user', 'password' => 'secret123']);
        $this->actingAs($me)->get('/account/settings')->assertDontSee('Нет пароля? Через');
        $this->get('/sso/login?confirm=1')->assertRedirect(route('account.settings'))->assertSessionHasErrors('sso');
    }

    public function test_backchannel_logout_block_and_restore(): void
    {
        $this->signIn(['sub' => 'u-11', 'email' => 'b@example.com', 'email_verified' => true]);
        $user = User::where('email', 'b@example.com')->sole();
        $event = fn (array $events, array $extra = []) => $this->post('/sso/backchannel', ['event_token' => $this->jwt(
            ['iss' => self::ISSUER, 'aud' => 'banq', 'iat' => time(), 'exp' => time() + 120, 'sub' => 'u-11', 'events' => $events] + $extra)]);

        // Чужая подпись — 400
        $this->post('/sso/backchannel', ['event_token' => 'a.b.c'])->assertStatus(400);

        // «Выйти везде» → сессия помечена → следующий запрос этой сессии выкидывает
        $this->keepSession();
        $event(['logout' => (object) []], ['sid' => 'sid-1'])->assertOk();
        $this->assertNotNull(DB::table('sso_sessions')->where('sid', 'sid-1')->value('revoked_at'));
        $this->get('/account')->assertRedirect(route('login'));
        $this->assertGuest();

        // Блокировка: пароль тоже не пускает
        $event(['user.blocked' => (object) []])->assertOk();
        $this->assertSame('user.blocked', $user->fresh()->disabled_reason);
        $user->forceFill(['password' => 'secret123'])->save();
        $this->post('/login', ['email' => 'b@example.com', 'password' => 'secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Разблокировали в SSO — следующий вход через SSO снимает отметку
        $this->signIn(['sub' => 'u-11']);
        $this->assertNull($user->fresh()->disabled_at);
        $this->assertAuthenticatedAs($user);

        // Удаление отложено → restored
        $event(['user.deleted' => ['mode' => 'scheduled']])->assertOk();
        $this->assertSame('user.deleted', $user->fresh()->disabled_reason);
        $event(['user.restored' => (object) []])->assertOk();
        $this->assertNull($user->fresh()->disabled_at);

        // Слияние: записи сайта переезжают на новый sub
        $event(['user.deleted' => ['mode' => 'merged', 'merged_into' => 'u-12']])->assertOk();
        $this->assertSame('u-12', $user->identities()->sole()->subject);
        $this->assertNull($user->fresh()->disabled_at);
    }

    /** A350: роль сменили в SSO — сайт узнаёт событием access.changed, без перезахода. */
    public function test_access_changed_updates_role_without_relogin(): void
    {
        $this->signIn(['sub' => 'u-21', 'email' => 'r@example.com', 'email_verified' => true, 'roles' => ['user'], 'access_level' => 20]);
        $user = User::where('email', 'r@example.com')->sole();
        $event = fn (array $data) => $this->post('/sso/backchannel', ['event_token' => $this->jwt(
            ['iss' => self::ISSUER, 'aud' => 'banq', 'iat' => time(), 'exp' => time() + 120, 'sub' => 'u-21',
                'events' => ['access.changed' => $data]])]);

        $event(['roles' => ['admin'], 'access_level' => 70, 'access_tier' => 'service_admin'])->assertOk();
        $this->assertSame('admin', $user->fresh()->role);

        $event(['roles' => ['user'], 'access_level' => 20, 'access_tier' => 'user'])->assertOk();
        $this->assertSame('user', $user->fresh()->role);

        // Роль, выданную на сайте руками, событие не отнимает
        $user->forceFill(['role' => 'editor', 'claim_sources' => null])->save();
        $event(['roles' => [], 'access_level' => 20, 'access_tier' => 'user'])->assertOk();
        $this->assertSame('editor', $user->fresh()->role);
    }

    /** A380–A381 · Профиль один, в TSOY ID: аватар — копией при входе, имя и фото — событием user.updated. */
    public function test_profile_and_avatar_come_from_tsoy_id_once(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAEAAAABACAIAAAAlC+aJAAAAY0lEQVR4nO3PQQ3AIADAQEAcElGHmIngcVnSU9DOs+/4s6UDXjWgNaA1oDWgNaA1oDWgNaA1oDWgNaA1oDWgNaA1oDWgNaA1oDWgNaA1oDWgNaA1oDWgNaA1oDWgNaA1oDWgfTAbAjhFugaDAAAAAElFTkSuQmCC');
        $hits = 0;
        Http::fake([self::ISSUER.'/avatar/*' => function () use ($png, &$hits) {
            $hits++;

            return Http::response($png, 200, ['Content-Type' => 'image/png']);
        }, 'https://evil.example/*' => Http::response($png, 200, ['Content-Type' => 'image/png'])]);

        $pic = self::ISSUER.'/avatar/u-31/512.webp?v=aaa111';
        $this->signIn(['sub' => 'u-31', 'email' => 'p@example.com', 'email_verified' => true, 'name' => 'Пётр', 'picture' => $pic]);
        $user = User::where('email', 'p@example.com')->sole();
        $this->assertNotNull($user->avatar);
        $this->assertFileExists(public_path($user->avatar));
        $this->assertSame('tsoy-id', $user->fromProvider('avatar'));
        $first = $user->avatar;

        // Повторный вход с тем же адресом — картинку не качаем
        $this->post('/logout');
        $this->signIn(['sub' => 'u-31', 'email' => 'p@example.com', 'email_verified' => true, 'name' => 'Пётр', 'picture' => $pic]);
        $this->assertSame(1, $hits);
        $this->assertSame($first, $user->fresh()->avatar);

        $event = fn (array $data) => $this->post('/sso/backchannel', ['event_token' => $this->jwt(
            ['iss' => self::ISSUER, 'aud' => 'banq', 'iat' => time(), 'exp' => time() + 120, 'sub' => 'u-31',
                'events' => ['user.updated' => $data]])]);

        // Сменил имя и фото в TSOY ID — копия обновилась без перезахода, старый файл убран
        $new = self::ISSUER.'/avatar/u-31/512.webp?v=bbb222';
        $event(['fields' => ['profile', 'picture'], 'claims' => ['sub' => 'u-31', 'family_name' => 'Ким', 'picture' => $new]])->assertOk();
        $user->refresh();
        $this->assertSame('Ким', $user->family_name);
        $this->assertNotSame($first, $user->avatar);
        $this->assertFileDoesNotExist(public_path($first));
        $this->assertSame(2, $hits);

        // Чужой хост в picture не качаем
        $event(['fields' => ['picture'], 'claims' => ['sub' => 'u-31', 'picture' => 'https://evil.example/x.png']])->assertOk();
        $this->assertStringContainsString('-sso-'.substr(md5($new), 0, 10), (string) $user->fresh()->avatar);

        // Фото убрали в TSOY ID — снимаем и здесь
        $event(['fields' => ['picture'], 'claims' => ['sub' => 'u-31', 'family_name' => 'Ким']])->assertOk();
        $this->assertNull($user->fresh()->avatar);

        // Своё фото, загруженное на сайте, TSOY ID не перетирает
        $user->forceFill(['avatar' => 'uploads/avatars/own.png', 'claim_sources' => ['name' => 'tsoy-id']])->save();
        $event(['fields' => ['picture'], 'claims' => ['sub' => 'u-31', 'picture' => $new]])->assertOk();
        $this->assertSame('uploads/avatars/own.png', $user->fresh()->avatar);

        // Старый TSID (без claims) — ничего не ломаем, данные приедут со входом
        $event(['fields' => ['profile']])->assertOk();
        $this->assertSame('Ким', $user->fresh()->family_name);

        File::delete(glob(public_path('uploads/avatars/'.$user->id.'-sso-*')) ?: []);
    }

    public function test_local_login_switch_and_logout_through_sso(): void
    {
        $this->get('/login')->assertOk()->assertSee('Войти через TSOY ID')->assertSee('Пароль');

        config(['sso.local_login' => false]);
        $this->get('/login')->assertRedirect(route('sso.login'));
        $this->get('/register')->assertRedirect(route('sso.login'));
        $this->post('/login', ['email' => 'x@example.com', 'password' => 'x'])->assertNotFound();

        // Не настроен SSO — пароль работает, что бы ни стояло в .env: иначе в сайт не войти вовсе
        app(Settings::class)->set(['sso.client_id' => ''], 'sso');
        $this->get('/login')->assertOk()->assertSee('Пароль')->assertDontSee('Войти через');

        $this->connect();
        config(['sso.local_login' => true]);
        $this->signIn(['sub' => 'u-13']);
        $this->keepSession();
        $this->post('/logout')->assertRedirectContains(self::ISSUER.'/logout?id_token_hint=');
        $this->assertSame(0, DB::table('sso_sessions')->count());
    }

    /** A392 · Тумблер в админке: «Войти» и «Регистрация» сразу ведут в SSO; аварийный вход — только сотрудникам. */
    public function test_admin_switch_sends_login_buttons_straight_to_sso(): void
    {
        $post = '<a href="'.url('/login?to=%2F').'"';
        $this->get('/')->assertSee($post, false);

        $editor = User::factory()->create(['role' => 'editor', 'email' => 'ed@example.com', 'password' => 'secret-pass']);
        $this->actingAs($editor)->put('/admin/sso/local', ['on' => 0])->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)->put('/admin/sso/local', ['on' => 0])->assertRedirect();
        $this->assertFalse(SsoConfig::localLogin());
        $this->post('/logout');

        $this->get('/')->assertSee('<a href="'.route('sso.login', ['to' => '/']).'"', false)->assertDontSee($post, false);
        $this->get('/login')->assertRedirect(route('sso.login'));
        $this->get('/register')->assertRedirect(route('sso.login'));
        $this->post('/login', ['email' => 'ed@example.com', 'password' => 'secret-pass'])->assertNotFound();

        // SSO лежит — сотрудник входит паролем по /login/staff, посетитель нет
        $guest = User::factory()->create(['role' => 'user', 'email' => 'g@example.com', 'password' => 'secret-pass']);
        $this->get('/login/staff')->assertOk()->assertSee('Пароль')->assertDontSee('Регистрация');
        $this->post('/login/staff', ['email' => 'g@example.com', 'password' => 'secret-pass'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login/staff', ['email' => 'ed@example.com', 'password' => 'secret-pass'])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($editor);
        $this->post('/logout');

        // .env закрыл пароль — аварийного входа тоже нет; форма включена — /login/staff ведёт на /login
        config(['sso.local_login' => false]);
        $this->get('/login/staff')->assertNotFound();
        config(['sso.local_login' => true]);
        app(Settings::class)->set(['sso.local_form' => true], 'sso');
        $this->get('/login/staff')->assertRedirect(route('login'));
        $this->get('/')->assertSee($post, false);
        $this->assertNotNull($guest);
    }

    public function test_install_link_needs_site_admin_and_this_portal(): void
    {
        Http::fake([self::ISSUER.'/portal/bootstrap' => Http::sequence()
            ->push(['ok' => true, 'issuer' => self::ISSUER, 'client_id' => 'other', 'client_secret' => 'x', 'portal' => ['base_url' => 'https://evil.example']])
            ->push(['ok' => true, 'issuer' => self::ISSUER, 'client_id' => 'banq-2', 'client_secret' => 'new-secret', 'app_name' => 'TSOY ID',
                'redirect_uri' => 'http://localhost/sso/callback', 'portal' => ['base_url' => 'http://localhost'],
                'owner' => ['sub' => 'u-own', 'email' => 'boss@example.com', 'login' => 'boss', 'name' => 'Босс']]),
        ]);
        $editor = User::factory()->create(['role' => 'editor']);
        $this->actingAs($editor)->get('/admin/sso')->assertForbidden();
        $this->get('/sso/install.php?ticket=t1')->assertRedirect(route('admin.sso.index', ['ticket' => 't1']));

        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/sso')->assertOk()->assertSee(url('/sso/callback'));

        $this->post('/admin/sso/install', ['link' => 'https://x/sso/install.php?ticket=t1'])->assertSessionHasErrors('link');
        $this->assertSame('banq', settings('sso.client_id'));

        $this->post('/admin/sso/install', ['link' => 'https://x/sso/install.php?ticket=t2'])->assertSessionDoesntHaveErrors();
        app(Settings::class)->flush();
        $this->assertSame('banq-2', settings('sso.client_id'));
        $this->assertSame('new-secret', SsoConfig::secret());

        // Владелец установки узнаётся по почте, даже если в SSO она не подтверждена
        $boss = User::factory()->create(['email' => 'boss@example.com', 'role' => 'admin']);
        $this->assertSame($boss->id, SsoUsers::resolve(['sub' => 'u-own', 'email' => 'boss@example.com', 'email_verified' => false])->id);
    }

    public function test_manual_secret_is_checked_before_saving(): void
    {
        $this->actingAs($this->admin())->put('/admin/sso', ['client_id' => 'banq', 'client_secret' => 'wrong'])->assertSessionHasErrors('client_secret');
        $this->put('/admin/sso', ['client_id' => 'banq', 'client_secret' => 's3cret'])->assertSessionDoesntHaveErrors();
        $this->put('/admin/sso', ['client_id' => 'banq', 'forget' => 1]);
        app(Settings::class)->flush();
        $this->assertFalse(SsoConfig::ready());
    }

    /** A601 · Окно входа поверх страницы: скрипт — гостю, старт запоминает, куда вернуть. */
    public function test_sign_in_window_opens_over_the_page(): void
    {
        app(Settings::class)->set(['sso.local_form' => false], 'sso');
        $this->get('/changelog')->assertOk()
            ->assertSee(self::ISSUER.'/assets/js/sso.js', false)
            ->assertSee('data-links="/sso/login"', false);

        $start = fn (array $body) => $this->post('/sso/login', $body, ['X-Requested-With' => 'sso.js'])->assertOk()->assertJsonStructure(['authorize_url']);
        $start(['to' => '/banks/kaspi#review-form', 'back' => '/banks/kaspi']);
        $this->assertSame(url('/banks/kaspi#review-form'), session('url.intended'));
        $start(['back' => '/deposits?sum=1']);
        $this->assertSame(url('/deposits?sum=1'), session('url.intended'));
        session()->forget('url.intended');
        foreach (['/login/staff', '//evil.example', 'https://evil.example'] as $back) {
            $start(['back' => $back]);
            $this->assertNull(session('url.intended'), $back);
        }

        $this->actingAs(User::factory()->create())->get('/changelog')->assertDontSee('/assets/js/sso.js', false);
    }

    public function test_portal_manifest_is_published(): void
    {
        $m = json_decode(file_get_contents(public_path('.well-known/sso-portal.json')), true);
        $this->assertSame(1, $m['sso_portal']);
        $this->assertSame(['admin', 'editor', 'user'], array_column($m['roles'], 'slug'));
        $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/i', $m['branding']['accent']);
        $this->assertFileExists(public_path(ltrim($m['branding']['logo'], '/')));
    }
}
