<?php

namespace Dong\FreeEmailAuth;

use Dong\FreeEmailAuth\Models\TrustedIp;
use Illuminate\Contracts\Auth\Authenticatable;

class TrustedIps
{
    public function isTrusted(Authenticatable $user, string $guard, ?string $ip): bool
    {
        if ($ip === null || $ip === '') {
            return false;
        }

        $record = TrustedIp::query()
            ->where('guard', $guard)
            ->where('user_id', (string) $user->getAuthIdentifier())
            ->where('ip_address', $ip)
            ->where('trusted_until', '>', now())
            ->first();

        if (! $record) {
            return false;
        }

        $record->forceFill(['last_used_at' => now()])->save();

        return true;
    }

    public function trust(Authenticatable $user, string $guard, string $ip, ?string $userAgent = null): TrustedIp
    {
        $days = max(1, (int) config('free-email-auth.trust_days', 30));

        return TrustedIp::query()->updateOrCreate(
            [
                'guard' => $guard,
                'user_id' => (string) $user->getAuthIdentifier(),
                'ip_address' => $ip,
            ],
            [
                'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 1000) : null,
                'trusted_until' => now()->addDays($days),
                'last_used_at' => now(),
            ],
        );
    }

    /**
     * Remove every trusted IP of a user, for example after a password reset.
     */
    public function forget(Authenticatable $user, ?string $guard = null): int
    {
        return TrustedIp::query()
            ->where('user_id', (string) $user->getAuthIdentifier())
            ->when($guard, fn ($q) => $q->where('guard', $guard))
            ->delete();
    }
}
