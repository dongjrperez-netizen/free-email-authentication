<?php

namespace Dong\FreeEmailAuth\Listeners;

use Dong\FreeEmailAuth\LoginChallenge;
use Dong\FreeEmailAuth\TrustedIps;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Runs on Laravel's Login event, so it works with any login system that uses
 * Laravel's session guard: Breeze, Jetstream / Fortify, laravel/ui, Filament,
 * Livewire, Inertia or a custom controller calling Auth::attempt().
 */
class ChallengeNewIpLogin
{
    public function __construct(
        protected LoginChallenge $challenge,
        protected TrustedIps $trustedIps,
    ) {
    }

    public function handle(Login $event): void
    {
        if (! config('free-email-auth.enabled', true) || $this->challenge->isCompleting()) {
            return;
        }

        if (! in_array($event->guard, (array) config('free-email-auth.guards', ['web']), true)) {
            return;
        }

        if (! app()->bound('request')) {
            return;
        }

        /** @var Request $request */
        $request = app('request');

        $guard = Auth::guard($event->guard);

        if (! $guard instanceof SessionGuard || ! $request->hasSession()) {
            return;
        }

        if ($this->trustedIps->isTrusted($event->user, $event->guard, $request->ip())) {
            return;
        }

        if ($this->challenge->emailFor($event->user) === null) {
            Log::warning('free-email-auth: user has no email address, so no login code could be sent. The login was allowed.', [
                'guard' => $event->guard,
                'user_id' => $event->user->getAuthIdentifier(),
            ]);

            return;
        }

        // Undo the login quietly: remove the session entry and the "remember
        // me" cookie without cycling the user's remember token (which would
        // sign them out everywhere) and without firing a Logout event.
        $this->undoLogin($request, $guard);

        $this->challenge->start($request, $event->user, $event->guard, (bool) $event->remember);

        // A login through a "remember me" cookie happens in the middle of an
        // ordinary page request, so stop that request right here.
        if ($guard->viaRemember()) {
            $guard->forgetUser();

            throw new HttpResponseException(
                $request->expectsJson()
                    ? response()->json(LoginChallengeResponse::json(), 403)
                    : redirect()->route('free-email-auth.show')
            );
        }

        // A normal login: let the login controller finish; the middleware
        // replaces its redirect with the code page.
        $request->attributes->set(LoginChallenge::REQUEST_FLAG, $event->guard);
    }

    public static function undoLogin(Request $request, SessionGuard $guard): void
    {
        $request->session()->forget($guard->getName());

        $cookies = $guard->getCookieJar();
        $cookies->unqueue($guard->getRecallerName());

        if ($request->cookies->has($guard->getRecallerName())) {
            $cookies->queue($cookies->forget($guard->getRecallerName()));
        }
    }
}
