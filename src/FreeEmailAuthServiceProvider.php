<?php

namespace Dong\FreeEmailAuth;

use Dong\FreeEmailAuth\Console\DoctorCommand;
use Dong\FreeEmailAuth\Console\PruneCommand;
use Dong\FreeEmailAuth\Limiter\LimiterDetector;
use Dong\FreeEmailAuth\Limiter\LoginLimiter;
use Dong\FreeEmailAuth\Listeners\AlertOwnerOnLockout;
use Dong\FreeEmailAuth\Listeners\LimitLoginAttempts;
use Dong\FreeEmailAuth\Http\Middleware\EnforceLoginVerification;
use Dong\FreeEmailAuth\Http\Middleware\ShowAttemptWarning;
use Dong\FreeEmailAuth\Listeners\ChallengeNewIpLogin;
use Dong\FreeEmailAuth\Listeners\TrustRegistrationIp;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class FreeEmailAuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/free-email-auth.php', 'free-email-auth');

        $this->app->singleton(TrustedIps::class);
        $this->app->singleton(LoginChallenge::class);
        $this->app->singleton(LimiterDetector::class);
        $this->app->singleton(LoginLimiter::class);
    }

    /**
     * Add the middleware to the "web" group. Going through the HTTP kernel
     * keeps it there when the kernel re-syncs its groups to the router.
     */
    protected function registerMiddleware(Router $router): void
    {
        $kernel = $this->app->bound(HttpKernel::class) ? $this->app->make(HttpKernel::class) : null;

        if ($kernel && method_exists($kernel, 'appendMiddlewareToGroup') && method_exists($kernel, 'getMiddlewareGroups')
            && isset($kernel->getMiddlewareGroups()['web'])) {
            $kernel->appendMiddlewareToGroup('web', EnforceLoginVerification::class);
            $kernel->appendMiddlewareToGroup('web', ShowAttemptWarning::class);
        } else {
            $router->pushMiddlewareToGroup('web', EnforceLoginVerification::class);
            $router->pushMiddlewareToGroup('web', ShowAttemptWarning::class);
        }

        // Route middleware such as "auth" is sorted ahead of group middleware,
        // so give ours a priority just before Laravel's authentication check.
        $priority = $this->withPriority($router->middlewarePriority);
        $router->middlewarePriority = $priority;

        if ($kernel && method_exists($kernel, 'getMiddlewarePriority') && method_exists($kernel, 'setMiddlewarePriority')) {
            $kernel->setMiddlewarePriority($this->withPriority($kernel->getMiddlewarePriority()));
        }
    }

    protected function hasSessionGuard(): bool
    {
        foreach ((array) config('free-email-auth.guards', ['web']) as $guard) {
            if (config("auth.guards.{$guard}.driver") === 'session') {
                return true;
            }
        }

        return false;
    }

    protected function withPriority(array $priority): array
    {
        if (in_array(EnforceLoginVerification::class, $priority, true)) {
            return $priority;
        }

        $position = array_search(AuthenticatesRequests::class, $priority, true);

        if ($position === false) {
            $position = array_search(\Illuminate\Auth\Middleware\Authenticate::class, $priority, true);
        }

        if ($position === false) {
            $priority[] = EnforceLoginVerification::class;

            return $priority;
        }

        array_splice($priority, $position, 0, [EnforceLoginVerification::class]);

        return $priority;
    }

    public function boot(Router $router): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'free-email-auth');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'free-email-auth');

        // Hard stop: with no session guard to protect, register nothing that
        // touches requests, so an unsupported app is never half-protected.
        // "php artisan free-email-auth:doctor" explains why.
        if ($this->hasSessionGuard()) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
            $this->registerMiddleware($router);

            Event::listen(Login::class, ChallengeNewIpLogin::class);
            Event::listen(Registered::class, TrustRegistrationIp::class);
            Event::subscribe(LimitLoginAttempts::class);
            Event::listen(Lockout::class, AlertOwnerOnLockout::class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([PruneCommand::class, DoctorCommand::class]);

            $this->publishes([
                __DIR__.'/../config/free-email-auth.php' => config_path('free-email-auth.php'),
            ], 'free-email-auth-config');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/free-email-auth'),
            ], 'free-email-auth-views');

            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->langPath('vendor/free-email-auth'),
            ], 'free-email-auth-lang');

            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'free-email-auth-migrations');
        }
    }
}
