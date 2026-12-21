<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserIdentity;
use App\Support\Profile\OidcClaims;
use App\Support\Profile\ProfileFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A208–A215 · Личные данные профиля, видимость на карточке, claims OIDC для будущего TSOY ID. */
class PersonalDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    private function user(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['name' => 'Аня', 'role' => 'user', 'city' => 'Алматы', 'country_code' => 'KZ']);
    }

    public function test_save_personal_data_and_privacy(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get('/account/settings')->assertOk()->assertSee('Личные данные')->assertSee('name="privacy[birthdate]"', false);

        $this->put('/account/settings/personal', [
            'given_name' => 'Анна', 'family_name' => 'Ким', 'middle_name' => 'Сергеевна',
            'birthdate' => '1990-05-17', 'gender' => 'female', 'phone_number' => '+7 (701) 123-45-67', 'website' => 'https://anna.example.kz',
            'privacy' => ['full_name' => 'public', 'birthdate' => 'age', 'gender' => 'members', 'phone' => 'private', 'website' => 'public'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('+77011234567', $user->phone_number);
        $this->assertSame('1990-05-17', $user->birthdate->format('Y-m-d'));
        $this->assertSame('age', ProfileFields::visibility($user, 'birthdate'));
        $this->assertSame('public', ProfileFields::visibility($user, 'location'), 'видимость, не пришедшая в форме, не сбрасывается');
        $this->assertSame('Анна Сергеевна Ким', $user->fullName());
    }

    public function test_personal_validation(): void
    {
        $user = $this->user();
        $this->actingAs($user)->put('/account/settings/personal', ['phone_number' => '8 701 123 45 67'])->assertSessionHasErrors('phone_number', errorBag: 'personal');
        $this->put('/account/settings/personal', ['birthdate' => now()->addDay()->format('Y-m-d')])->assertSessionHasErrors('birthdate', errorBag: 'personal');
        $this->put('/account/settings/personal', ['gender' => 'robot'])->assertSessionHasErrors('gender', errorBag: 'personal');
        $this->put('/account/settings/personal', ['privacy' => ['phone' => 'age']])->assertSessionHasErrors('privacy.phone', errorBag: 'personal');
        $this->put('/account/settings/personal', ['website' => 'javascript:alert(1)'])->assertSessionHasErrors('website', errorBag: 'personal');
    }

    public function test_public_card_shows_only_allowed_fields(): void
    {
        $birth = now()->subYears(30)->subDays(3);
        $user = $this->user([
            'given_name' => 'Анна', 'family_name' => 'Ким', 'birthdate' => $birth, 'gender' => 'female',
            'phone_number' => '+77011234567', 'website' => 'https://anna.example.kz',
            'privacy' => ['full_name' => 'members', 'birthdate' => 'age', 'gender' => 'private', 'phone' => 'members', 'website' => 'public'],
        ]);

        // Гость: возраст и сайт; ни фамилии, ни телефона, ни пола
        $this->get('/u/'.$user->username)->assertOk()
            ->assertSee('30 лет')->assertSee('anna.example.kz')->assertSee('Алматы')
            ->assertDontSee('Анна Ким')->assertDontSee('+7 701 123 45 67')->assertDontSee('Женский');

        // Вошедший: и фамилия, и телефон; пол — по-прежнему нет
        $this->actingAs($this->user(['email' => 'b@example.kz', 'name' => 'Боря']))->get('/u/'.$user->username)
            ->assertSee('Анна Ким')->assertSee('+7 701 123 45 67')->assertDontSee('Женский');

        // Город скрыт — не виден на карточке, но остаётся в настройках владельца (A582: шапка кабинета короче)
        $user->update(['privacy' => ['location' => 'private'] + $user->privacy]);
        $this->get('/u/'.$user->username)->assertDontSee('Алматы');
        $this->actingAs($user)->get('/account/settings')->assertSee('value="Алматы"', false);
        $this->assertArrayNotHasKey('phone_number', $user->toArray(), 'телефон и дата рождения не попадают в JSON');
    }

    public function test_birthdate_formats(): void
    {
        $user = $this->user(['birthdate' => '1990-05-17', 'privacy' => ['birthdate' => 'birthday']]);
        $this->assertSame('17 мая', ProfileFields::birthdateText($user));
        $user->privacy = ['birthdate' => 'full'];
        $this->assertSame('17 мая 1990', ProfileFields::birthdateText($user));
        $user->privacy = ['birthdate' => 'private'];
        $this->assertNull(ProfileFields::birthdateText($user));
    }

    public function test_oidc_claims_fill_profile_without_overwriting_own_data(): void
    {
        $user = $this->user(['given_name' => 'Аня', 'email' => 'anna@example.kz']);

        $changed = OidcClaims::apply($user, [
            'sub' => 'tsoy-42', 'email' => 'anna@example.kz', 'email_verified' => true,
            'given_name' => 'Анна', 'family_name' => 'Ким', 'birthdate' => '1990-05-17', 'gender' => 'female',
            'phone_number' => '+77011234567', 'phone_number_verified' => true, 'locale' => 'ru', 'zoneinfo' => 'Asia/Almaty',
            'address' => ['locality' => 'Астана', 'country' => 'kz'],
        ]);

        $user->refresh();
        $this->assertSame('Аня', $user->given_name, 'своё имя пользователя не перетёрто');
        $this->assertSame('Ким', $user->family_name);
        $this->assertSame('Алматы', $user->city, 'город уже был указан');
        $this->assertNotNull($user->phone_verified_at);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(OidcClaims::TSOY_ID, $user->fromProvider('family_name'));
        $this->assertNull($user->fromProvider('given_name'));
        $this->assertContains('birthdate', $changed);
        $this->assertSame('tsoy-42', UserIdentity::sole()->subject);

        // Поле от провайдера в кабинете не меняется, а видимость — меняется
        $this->actingAs($user)->get('/account/settings')->assertSee('TSOY ID');
        $this->put('/account/settings/personal', ['family_name' => 'Иванова', 'given_name' => 'Анна', 'privacy' => ['full_name' => 'public']])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame('Ким', $user->family_name);
        $this->assertSame('Анна', $user->given_name);
        $this->assertSame('public', ProfileFields::visibility($user, 'full_name'));

        // Повторный вход обновляет то, что пришло от провайдера
        OidcClaims::apply($user, ['sub' => 'tsoy-42', 'family_name' => 'Ким-Ли', 'birthdate' => '0000-05-17']);
        $user->refresh();
        $this->assertSame('Ким-Ли', $user->family_name);
        $this->assertSame('1990-05-17', $user->birthdate->format('Y-m-d'), 'дата без года не затирает полную');
        $this->assertSame(1, UserIdentity::count());

        $claims = OidcClaims::toClaims($user);
        $this->assertSame('Ким-Ли', $claims['family_name']);
        $this->assertSame(['locality' => 'Алматы', 'country' => 'KZ'], $claims['address']);
        $this->assertSame($user->username, $claims['preferred_username']);
    }

    public function test_admin_edits_personal_fields_and_phone_is_normalized(): void
    {
        $user = $this->user();
        $this->actingAs($this->admin())->get('/admin/users/'.$user->id.'/edit')->assertOk()->assertSee('Личные данные');
        $this->put('/admin/users/'.$user->id, [
            'name' => 'Аня', 'email' => $user->email, 'role' => 'user', 'family_name' => 'Ким', 'phone_number' => '+998 90 123 45 67', 'gender' => '',
        ])->assertRedirect();
        $user->refresh();
        $this->assertSame('Ким', $user->family_name);
        $this->assertSame('+998901234567', $user->phone_number);
        $this->assertSame('+998 901 234 567', ProfileFields::formatPhone($user->phone_number));
    }
}
