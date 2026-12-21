<?php

namespace Dong\FreeEmailAuth\Limiter;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Keys and counters for failed logins.
 *
 * - "email + IP" block: after "max_attempts" failures for the same email and
 *   IP, further tries are refused for "decay_minutes". It runs in every mode
 *   except "off", so the 5-attempt rule never depends on the app's own
 *   limiter (which may count differently, or not fire Laravel's Lockout event).
 * - "IP" block: the wider limit for one IP trying many emails.
 * - "failures" counter: how many attempts were made, for the owner alert.
 *
 * A block always lasts the full period from the failure that started it, not
 * from the first failure, so it never ends early.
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

    public function emailBlockKey(string $username, ?string $ip): string
    {
        return 'free-email-auth:blocked:'.sha1($username.'|'.$ip);
    }

    public function ipBlockKey(?string $ip): string
    {
        return 'free-email-auth:blocked-ip:'.sha1((string) $ip);
    }

    /**
     * The cache store the counters live in: the same one Laravel's RateLimiter
     * uses (cache.limiter, or the default store).
     */
    public function store(): Repository
    {
        return Cache::store(config('cache.limiter') ?: null);
    }

    /**
     * Seconds until this login may be tried again, or 0 when it is not blocked.
     *
     * @return array{0: int, 1: string|null} [seconds, "email" or "ip"]
     */
    public function blockedFor(string $username, ?string $ip): array
    {
        if (! $this->enabled()) {
            return [0, null];
        }

        if (($seconds = $this->secondsLeft($this->emailBlockKey($username, $ip))) > 0) {
            return [$seconds, 'email'];
        }

        if (($seconds = $this->secondsLeft($this->ipBlockKey($ip))) > 0) {
            return [$seconds, 'ip'];
        }

        return [0, null];
    }

    /**
     * Record a failed login.
     *
     * @return string|null "email" or "ip" when this failure started a block, otherwise null
     */
    public function hit(string $username, ?string $ip): ?string
    {
        RateLimiter::hit($this->failuresKey($username, $ip), max($this->emailDecay(), $this->ipDecay()));

        $started = null;

        $emailAttempts = RateLimiter::hit($this->emailKey($username, $ip), $this->emailDecay());

        if ($emailAttempts >= $this->emailMax() && $this->block($this->emailBlockKey($username, $ip), $this->emailDecay())) {
            RateLimiter::clear($this->emailKey($username, $ip));
            $started = 'email';
        }

        $ipAttempts = RateLimiter::hit($this->ipKey($ip), $this->ipDecay());

        if ($ipAttempts >= $this->ipMax() && $this->block($this->ipBlockKey($ip), $this->ipDecay())) {
            RateLimiter::clear($this->ipKey($ip));
            $started ??= 'ip';
        }

        return $started;
    }

    /**
     * Start a block. Returns false when one is already running.
     */
    protected function block(string $key, int $seconds): bool
    {
        return $this->store()->add($key, now()->addSeconds($seconds)->getTimestamp(), $seconds);
    }

    protected function secondsLeft(string $key): int
    {
        $until = (int) $this->store()->get($key, 0);

        return max(0, $until - now()->getTimestamp());
    }

    public function failures(string $username, ?string $ip): int
    {
        return (int) RateLimiter::attempts($this->failuresKey($username, $ip));
    }

    public function ipFailures(?string $ip): int
    {
        // The counter is reset when a block starts, so count the block itself.
        return (int) RateLimiter::attempts($this->ipKey($ip))
            + ($this->secondsLeft($this->ipBlockKey($ip)) > 0 ? $this->ipMax() : 0);
    }

    /**
     * After a successful login, forget the email + IP failures. The IP-wide
     * counter is kept on purpose: one good account must not reset it.
     */
    public function clear(string $username, ?string $ip): void
    {
        RateLimiter::clear($this->emailKey($username, $ip));
        RateLimiter::clear($this->failuresKey($username, $ip));
        $this->store()->forget($this->emailBlockKey($username, $ip));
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

    /**
     * The popup text shown after the failure that starts the block.
     */
    public function warningMessage(): string
    {
        $max = $this->emailMax();

        $message = trans('free-email-auth::messages.attempt_warning', [
            'attempts' => $max,
            'next' => $max + 1,
            'minutes' => (int) ceil($this->emailDecay() / 60),
        ]);

        $contact = trim((string) config('free-email-auth.warning.contact', ''));

        return $contact === ''
            ? $message
            : $message.' '.trans('free-email-auth::messages.attempt_warning_contact', ['contact' => $contact]);
    }

    public function errorField(): string
    {
        return (string) (config('free-email-auth.limiter.error_field')
            ?: config('free-email-auth.limiter.username_field', 'email'));
    }
}
