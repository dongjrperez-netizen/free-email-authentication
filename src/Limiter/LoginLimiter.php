<?php

namespace Dong\FreeEmailAuth\Limiter;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Keys and counters for failed logins.
 *
 * - "email + IP" block: this package's own limiter (only in "package" mode).
 * - "IP" block: the wider limit for one IP trying many emails (all modes).
 * - "failures" counter: counts failures in every mode, so the owner alert can
 *   say how many attempts were made even when the app's own limiter blocks.
 */
class LoginLimiter
{
    public function __construct(protected LimiterDetector $detector)
    {
    }

    public function enabled(): bool
    {
        return $this->detector->mode() !== 'off';
    }

    public function usesPackageLimiter(): bool
    {
        return $this->detector->mode() === 'package';
    }

    public function username(Request $request, array $credentials = []): string
    {
        $field = (string) config('free-email-auth.limiter.username_field', 'email');

        $value = $credentials[$field] ?? $request->input($field) ?? $request->input('form.'.$field) ?? '';

        return Str::transliterate(Str::lower(trim((string) $value)));
    }

    public function emailKey(string $username, ?string $ip): string
    {
        return 'free-email-auth:login:'.sha1($username.'|'.$ip);
    }

    public function ipKey(?string $ip): string
    {
        return 'free-email-auth:login-ip:'.sha1((string) $ip);
    }

    public function failuresKey(string $username, ?string $ip): string
    {
        return 'free-email-auth:failures:'.sha1($username.'|'.$ip);
    }

    public function emailMax(): int
    {
        return max(1, (int) config('free-email-auth.limiter.max_attempts', 5));
    }

    public function emailDecay(): int
    {
        return max(1, (int) config('free-email-auth.limiter.decay_minutes', 15)) * 60;
    }

    public function ipMax(): int
    {
        return max(1, (int) config('free-email-auth.limiter.ip_max_attempts', 20));
    }

    public function ipDecay(): int
    {
        return max(1, (int) config('free-email-auth.limiter.ip_decay_minutes', 15)) * 60;
    }

    /**
     * Seconds until this login may be tried again, or 0 when it is not blocked.
     *
     * @return array{0: int, 1: string|null} [seconds, "email" or "ip"]
     */
    public function blockedFor(string $username, ?string $ip): array
    {
        if ($this->usesPackageLimiter() && RateLimiter::tooManyAttempts($this->emailKey($username, $ip), $this->emailMax())) {
            return [RateLimiter::availableIn($this->emailKey($username, $ip)), 'email'];
        }

        if (RateLimiter::tooManyAttempts($this->ipKey($ip), $this->ipMax())) {
            return [RateLimiter::availableIn($this->ipKey($ip)), 'ip'];
        }

        return [0, null];
    }

    /**
     * Record a failed login. Returns true when this failure started a block.
     */
    public function hit(string $username, ?string $ip): bool
    {
        RateLimiter::hit($this->failuresKey($username, $ip), max($this->emailDecay(), $this->ipDecay()));

        $blocked = false;

        if ($this->usesPackageLimiter()) {
            RateLimiter::hit($this->emailKey($username, $ip), $this->emailDecay());
            $blocked = RateLimiter::attempts($this->emailKey($username, $ip)) >= $this->emailMax();
        }

        RateLimiter::hit($this->ipKey($ip), $this->ipDecay());

        return $blocked || RateLimiter::attempts($this->ipKey($ip)) >= $this->ipMax();
    }

    public function failures(string $username, ?string $ip): int
    {
        return (int) RateLimiter::attempts($this->failuresKey($username, $ip));
    }

    public function ipFailures(?string $ip): int
    {
        return (int) RateLimiter::attempts($this->ipKey($ip));
    }

    /**
     * After a successful login, forget the email + IP failures. The IP-wide
     * counter is kept on purpose: one good account must not reset it.
     */
    public function clear(string $username, ?string $ip): void
    {
        RateLimiter::clear($this->emailKey($username, $ip));
        RateLimiter::clear($this->failuresKey($username, $ip));
    }

    public function message(int $seconds): string
    {
        $replace = ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)];

        $message = trans('auth.throttle', $replace);

        // Use the app's own wording when it has one, otherwise ours.
        return $message === 'auth.throttle'
            ? trans('free-email-auth::messages.throttle', $replace)
            : $message;
    }

    public function errorField(): string
    {
        return (string) (config('free-email-auth.limiter.error_field')
            ?: config('free-email-auth.limiter.username_field', 'email'));
    }
}
