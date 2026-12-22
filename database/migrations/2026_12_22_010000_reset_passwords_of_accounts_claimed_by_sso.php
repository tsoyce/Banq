<?php

use App\Support\Profile\OidcClaims;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A586 · Записи, которые завели на сайте до привязки TSOY ID: их пароль задан без подтверждения почты. Для новых
 * привязок это закрыто в SsoUsers::claimByEmail, здесь — уже привязанные. Не трогаем сотрудников с ролью, выданной на
 * сайте руками (в том числе владельца), и записи, созданные самим входом через TSOY ID.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('users')->join('user_identities', 'user_identities.user_id', '=', 'users.id')
            ->where('user_identities.provider', OidcClaims::TSOY_ID)
            ->get(['users.id', 'users.role', 'users.claim_sources', 'users.created_at', 'user_identities.created_at as linked_at']);
        foreach ($rows as $r) {
            $bySso = (json_decode((string) $r->claim_sources, true)['role'] ?? null) === OidcClaims::TSOY_ID;
            $before = $r->created_at && $r->linked_at && strtotime($r->created_at) < strtotime($r->linked_at) - 60;
            if ($before && ($r->role === 'user' || $bySso)) {
                DB::table('users')->where('id', $r->id)->update(['password' => Hash::make(Str::random(40)), 'remember_token' => Str::random(60)]);
            }
        }
    }

    public function down(): void {}
};
