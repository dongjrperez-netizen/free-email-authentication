<?php

namespace Dong\FreeEmailAuth\Listeners;

use Dong\FreeEmailAuth\Limiter\LimiterDetector;
use Dong\FreeEmailAuth\Limiter\LoginLimiter;
use Dong\FreeEmailAuth\LoginChallenge;
use Dong\FreeEmailAuth\Mail\SecurityAlertMail;
use Dong\FreeEmailAuth\Support\UserAgent;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Emails SECURITY_ALERT_EMAIL when a login is blocked, by this package's
 * limiter or by the app's own (Breeze, Fortify and laravel/ui all fire
 * Laravel's Lockout event).
 */
class AlertOwnerOnLockout
{
    public function __construct(
        protected LoginLimiter $limiter,
        protected LimiterDetector $detector,
    ) {
    }

    public function handle(Lockout $event): void
    {
        if (! config('free-email-auth.enabled', true) || ! $this->limiter->enabled()) {
            return;
        }

        $to = (string) config('free-email-auth.alert.email');

        if ($to === '') {
            Log::warning('free-email-auth: a login was blocked but SECURITY_ALERT_EMAIL is not set, so no alert was sent.');

            return;
        }

        $request = $event->request;
        $ip = (string) $request->ip();
        // The username of the attempt this request is handling (set by our
        // listener; Livewire forms do not send it as a normal input).
        $username = (string) ($request->attributes->get(LimitLoginAttempts::USERNAME) ?? $this->limiter->username($request));

        [$seconds, $type] = $this->limiter->blockedFor($username, $ip);
        $blockedByPackage = $seconds > 0;

        if ($seconds <= 0) {
            // Blocked by the app's own limiter: read its key when it uses the
            // usual "email|ip" format, otherwise assume the configured period.
            $seconds = RateLimiter::availableIn(Str::transliterate(Str::lower($username).'|'.$ip));
            $seconds = $seconds > 0 ? $seconds : $this->limiter->emailDecay();
            $type = 'email';
        }

        // One alert per block period, per attempted email and per IP address.
        $emailLock = 'free-email-auth:alerted:email:'.sha1($username);
        $ipLock = 'free-email-auth:alerted:ip:'.sha1($ip);

        if (Cache::has($emailLock) || Cache::has($ipLock)) {
            return;
        }

        // A hard cap per hour protects the inbox and the email sending quota
        // when an attacker rotates both emails and IP addresses.
        $hourKey = 'free-email-auth:alerts:'.now()->format('YmdH');
        $max = max(1, (int) config('free-email-auth.alert.max_per_hour', 10));
        Cache::add($hourKey, 0, 3600);

        if ((int) Cache::get($hourKey, 0) >= $max) {
            return;
        }

        if (! Cache::add($emailLock, true, $seconds) || ! Cache::add($ipLock, true, $seconds)) {
            return;
        }

        Cache::increment($hourKey);

        $attempts = $type === 'ip'
            ? $this->limiter->ipFailures($ip)
            : max($this->limiter->failures($username, $ip), (int) RateLimiter::attempts(Str::transliterate(Str::lower($username).'|'.$ip)));

        LoginChallenge::deliver($to, new SecurityAlertMail(
            attemptedEmail: $username !== '' ? $username : '(none given)',
            ipAddress: $ip,
            occurredAt: now()->timezone((string) config('app.timezone', 'UTC'))->format('Y-m-d H:i:s T'),
            occurredAtUtc: now()->utc()->format('Y-m-d H:i:s').' UTC',
            device: UserAgent::describe($request->userAgent()),
            userAgent: mb_substr((string) $request->userAgent(), 0, 500),
            attempts: $attempts,
            blockMinutes: (int) ceil($seconds / 60),
            blockType: $type ?? 'email',
            limiterName: $blockedByPackage ? 'free-email-authentication' : (string) ($this->detector->resolve()['existing'] ?? 'existing limiter'),
            appName: (string) config('app.name', 'Laravel'),
            appUrl: (string) config('app.url', ''),
        ));
    }
}
