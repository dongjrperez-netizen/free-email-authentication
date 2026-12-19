<?php

namespace Dong\FreeEmailAuth\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $guard
 * @property string $user_id
 * @property string $ip_address
 * @property \Illuminate\Support\Carbon $trusted_until
 * @property \Illuminate\Support\Carbon|null $last_used_at
 */
class TrustedIp extends Model
{
    protected $guarded = [];

    protected $casts = [
        'trusted_until' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    public function getTable()
    {
        return config('free-email-auth.tables.trusted_ips', 'free_email_auth_trusted_ips');
    }
}
