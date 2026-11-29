<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A208 · Личные данные профиля. Имена колонок — как стандартные claims OpenID Connect
 * (given_name, family_name, middle_name, birthdate, gender, phone_number, website, locale, zoneinfo),
 * чтобы будущий вход через TSOY ID (id.tsoy.my) раскладывал ответ без перевода имён.
 * `name` остаётся отображаемым именем (claim `name`/`nickname`), `city`/`country_code` (A28) — address.locality/country.
 *
 * privacy — кто видит поле на публичной карточке: {full_name, birthdate, gender, location, phone, website}
 * (значения — App\Support\Profile\ProfileFields). claim_sources — какие поля пришли от провайдера входа
 * {поле: 'tsoy-id'}: такие поля в кабинете только для чтения, правятся у провайдера.
 *
 * A209 · user_identities — внешние учётные записи (провайдер + sub). Отдельная таблица:
 * у одного человека может быть несколько провайдеров, а sub уникален только внутри провайдера.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('given_name', 60)->nullable()->after('username');
            $table->string('family_name', 60)->nullable()->after('given_name');
            $table->string('middle_name', 60)->nullable()->after('family_name');   // отчество / второе имя
            $table->date('birthdate')->nullable();
            $table->string('gender', 16)->nullable();                              // female | male (OIDC — строка)
            $table->string('phone_number', 20)->nullable();                        // E.164: +77011234567
            $table->timestamp('phone_verified_at')->nullable();                    // claim phone_number_verified
            $table->string('website', 191)->nullable();
            $table->string('locale', 10)->nullable();                              // ru, kk, en-US
            $table->string('zoneinfo', 40)->nullable();                            // Asia/Almaty
            $table->json('privacy')->nullable();
            $table->json('claim_sources')->nullable();
            $table->timestamp('claims_synced_at')->nullable();
        });

        Schema::create('user_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 40);                                        // tsoy-id
            $table->string('subject', 191);                                        // claim sub
            $table->string('email', 191)->nullable();
            $table->json('claims')->nullable();                                    // последний ответ userinfo / id_token
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'subject']);
            $table->unique(['user_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_identities');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['given_name', 'family_name', 'middle_name', 'birthdate', 'gender', 'phone_number', 'phone_verified_at',
                'website', 'locale', 'zoneinfo', 'privacy', 'claim_sources', 'claims_synced_at']);
        });
    }
};
