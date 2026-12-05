<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A281 · Вход через TSOY ID.
 *
 * users.email — NULL: у части людей в SSO почты нет вовсе (перенесены из сервисов с входом по логину),
 * а заводить их всё равно нужно. UNIQUE на NULL не срабатывает — второй такой человек тоже заведётся.
 * users.disabled_at/disabled_reason — SSO заблокировал, удалил или закрыл доступ к порталу: учётная запись
 * не входит, данные целы (их судьбу решает администратор).
 * sso_sessions — чья сессия чья: приёмник событий SSO помечает сессию отозванной, а гасит её
 * middleware на следующем запросе. Подмена session_id работала бы только при файловых сессиях.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->timestamp('disabled_at')->nullable();
            $table->string('disabled_reason', 40)->nullable(); // user.blocked | user.deleted | access.revoked
        });

        Schema::create('sso_sessions', function (Blueprint $table) {
            $table->string('session_id', 128)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 191)->index();   // claim sub
            $table->string('sid', 191)->nullable()->index(); // claim sid — сессия на стороне SSO
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_sessions');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['disabled_at', 'disabled_reason']);
        });
    }
};
