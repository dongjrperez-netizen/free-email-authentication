<?php

namespace Dong\FreeEmailAuth\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $guard
 * @property string $user_id
 * @property string $ip_address
 * @property string $code_hash
 * @property int $attempts
 * @property \Illuminate\Support\Carbon $expires_at
 * @property \Illuminate\Support\Carbon|null $used_at
 */
class LoginCode extends Model
{
    protected $guarded = [];

    protected $hidden = ['code_hash'];

    protected $casts = [
        'attempts' => 'integer',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public function getTable()
    {
        return config('free-email-auth.tables.login_codes', 'free_email_auth_login_codes');
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isUsable(): bool
    {
        return $this->used_at === null
            && ! $this->isExpired()
            && $this->attempts < (int) config('free-email-auth.code.max_attempts', 5);
    }
}
