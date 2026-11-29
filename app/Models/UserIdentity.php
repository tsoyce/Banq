<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A209 · Внешняя учётная запись пользователя: провайдер входа (tsoy-id) + его sub. Заполняет OidcClaims::apply(). */
class UserIdentity extends Model
{
    protected $fillable = ['user_id', 'provider', 'subject', 'email', 'claims', 'last_login_at'];

    protected $hidden = ['claims'];

    protected function casts(): array
    {
        return ['claims' => 'array', 'last_login_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
