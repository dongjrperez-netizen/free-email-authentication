<?php

namespace Dong\FreeEmailAuth\Listeners;

use Dong\FreeEmailAuth\Limiter\LoginLimiter;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Hooks into Laravel's own auth events (Attempting, Failed, Login), so it
 * works with any login code that calls Auth::attempt().
 */
class LimitLoginAttempts
{
    public function __construct(protected LoginLimiter $limiter)
    {
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            Attempting::class => 'onAttempting',
            Failed::class => 'onFailed',
            Login::class => 'onLogin',
        ];
    }

    public function onAttempting(Attempting $event): void
    {
        if (! $request = $this->request($event->guard)) {
            return;
        }

        $username = $this->limiter->username($request, (array) $event->credentials);

        [$seconds] = $this->limiter->blockedFor($username, $request->ip());

        if ($seconds <= 0) {
            return;
        }

        event(new Lockout($request));

        throw ValidationException::withMessages([
            $this->limiter->errorField() => $this->limiter->message($seconds),
        ])->status(429);
    }

    public function onFailed(Failed $event): void
    {
        if (! $request = $this->request($event->guard)) {
            return;
        }

        $username = $this->limiter->username($request, (array) $event->credentials);

        if ($this->limiter->hit($username, $request->ip())) {
            // The block starts now: tell the owner right away.
            event(new Lockout($request));
        }
    }

    public function onLogin(Login $event): void
    {
        if (! $request = $this->request($event->guard)) {
            return;
        }

        $field = (string) config('free-email-auth.limiter.username_field', 'email');
        $username = $this->limiter->username($request, [$field => $event->user->{$field} ?? null]);

        $this->limiter->clear($username, $request->ip());
    }

    protected function request(string $guard): ?Request
    {
        if (! config('free-email-auth.enabled', true) || ! $this->limiter->enabled()) {
            return null;
        }

        if (! in_array($guard, (array) config('free-email-auth.guards', ['web']), true)) {
            return null;
        }

        return app()->bound('request') ? app('request') : null;
    }
}
