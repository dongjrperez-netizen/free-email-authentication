<?php

namespace Dong\FreeEmailAuth\Http\Middleware;

use Closure;
use Dong\FreeEmailAuth\Listeners\ChallengeNewIpLogin;
use Dong\FreeEmailAuth\Listeners\LoginChallengeResponse;
use Dong\FreeEmailAuth\LoginChallenge;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Added to the "web" middleware group automatically.
 *
 * 1. After a login request that needed a code, it makes sure the user is not
 *    signed in and sends the browser to the code page.
 * 2. While a code is pending, it sends any visit to a page that needs login
 *    to the code page.
 */
class EnforceLoginVerification
{
    public function __construct(protected LoginChallenge $challenge)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('free-email-auth.enabled', true)) {
            return $next($request);
        }

        if (! $request->routeIs('free-email-auth.*')
            && $this->routeNeedsLogin($request)
            && $this->challenge->pending($request) !== null
            && Auth::guest()) {
            return $this->toCodePage($request);
        }

        $response = $next($request);

        $guardName = $request->attributes->get(LoginChallenge::REQUEST_FLAG);

        if (! $guardName) {
            return $response;
        }

        $guard = Auth::guard($guardName);

        if ($guard instanceof SessionGuard) {
            // The login controller may have run more code after the Login
            // event; make sure nothing of the login survives this request.
            ChallengeNewIpLogin::undoLogin($request, $guard);
            $guard->forgetUser();
        }

        if ($request->expectsJson() || $response instanceof RedirectResponse) {
            return $this->toCodePage($request);
        }

        // Livewire and similar responses are left alone; the next page that
        // needs login is sent to the code page by step 2 above.
        return $response;
    }

    protected function toCodePage(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json(LoginChallengeResponse::json(), 403);
        }

        return redirect()->route('free-email-auth.show');
    }

    protected function routeNeedsLogin(Request $request): bool
    {
        $route = $request->route();

        if (! $route || ! method_exists($route, 'gatherMiddleware')) {
            return false;
        }

        $names = $route->gatherMiddleware();

        foreach ($names as $middleware) {
            if (is_string($middleware) && ($middleware === 'auth' || str_starts_with($middleware, 'auth:'))) {
                return true;
            }
        }

        // Resolve aliases to classes so custom middleware that extends
        // Laravel's Authenticate (App\Http\Middleware\Authenticate, Filament,
        // and so on) is recognised too.
        try {
            $resolved = app('router')->resolveMiddleware($names);
        } catch (\Throwable) {
            return false;
        }

        foreach ($resolved as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            $class = explode(':', $middleware, 2)[0];

            if (class_exists($class) && is_a($class, Authenticate::class, true)) {
                return true;
            }
        }

        return false;
    }
}
