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
    /** Request attribute with the username of the current login attempt. */
    public const USERNAME = 'free-email-auth.username';

    /** Session flash key holding the popup text. */
    public const SESSION_KEY = 'free-email-auth.attempt_warning';

    /** Browser event (window) that opens the popup. */
    public const BROWSER_EVENT = 'free-email-auth-warning';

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
        $request->attributes->set(self::USERNAME, $username);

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
        $request->attributes->set(self::USERNAME, $username);

        $started = $this->limiter->hit($username, $request->ip());

        if ($started === null) {
            return;
        }

        // The block starts with this failure: tell the owner right away.
        event(new Lockout($request));

        if ($started === 'email') {
            $this->warn($request);
        }
    }

    /**
     * Show the "next attempt will be blocked" popup. Normal pages and Inertia
     * read it from the session after the redirect; Livewire gets a browser
     * event because its login form does not reload the page.
     */
    protected function warn(Request $request): void
    {
        if (! config('free-email-auth.warning.enabled', true)) {
            return;
        }

        $message = $this->limiter->warningMessage();

        if ($request->headers->has('X-Livewire') && class_exists('Livewire\Livewire')) {
            try {
                $component = app('livewire')->current();

                if ($component && method_exists($component, 'dispatch')) {
                    $component->dispatch(self::BROWSER_EVENT, message: $message);

                    return;
                }
            } catch (\Throwable) {
                // Fall back to the session below.
            }
        }

        if ($request->hasSession()) {
            $request->session()->flash(self::SESSION_KEY, $message);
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
