<?php

namespace Dong\FreeEmailAuth\Limiter;

use Illuminate\Support\Facades\Route;

/**
 * Looks for a login limiter the app already has, so this package does not
 * add a second one.
 */
class LimiterDetector
{
    protected ?array $result = null;

    /**
     * @return array{mode: string, existing: string|null}
     *   mode: "package", "existing" or "off"; existing: what was found.
     */
    public function resolve(): array
    {
        if ($this->result !== null) {
            return $this->result;
        }

        $configured = strtolower((string) config('free-email-auth.limiter.mode', 'auto'));

        if (in_array($configured, ['package', 'existing', 'off'], true)) {
            return $this->result = [
                'mode' => $configured,
                'existing' => $configured === 'existing' ? 'set in config' : null,
            ];
        }

        $found = $this->detect();

        return $this->result = [
            'mode' => $found ? 'existing' : 'package',
            'existing' => $found,
        ];
    }

    public function mode(): string
    {
        return $this->resolve()['mode'];
    }

    public function flush(): void
    {
        $this->result = null;
    }

    /**
     * The name of the limiter found, or null.
     */
    public function detect(): ?string
    {
        if (class_exists('Laravel\Fortify\Fortify') && config('fortify.limiters.login')) {
            return 'Laravel Fortify / Jetstream (fortify.limiters.login)';
        }

        foreach ([
            'App\Http\Requests\Auth\LoginRequest' => 'Laravel Breeze (LoginRequest)',
            'App\Livewire\Forms\LoginForm' => 'Laravel Breeze Livewire (LoginForm)',
        ] as $class => $name) {
            if (class_exists($class) && method_exists($class, 'ensureIsNotRateLimited')) {
                return $name;
            }
        }

        if (class_exists('App\Http\Controllers\Auth\LoginController')
            && in_array('Illuminate\Foundation\Auth\ThrottlesLogins', class_uses_recursive('App\Http\Controllers\Auth\LoginController'), true)) {
            return 'laravel/ui (ThrottlesLogins)';
        }

        if (class_exists('Filament\Pages\Auth\Login') || class_exists('Filament\Auth\Pages\Login')) {
            return 'Filament login page';
        }

        if ($route = $this->loginRouteWithThrottle()) {
            return "throttle middleware on the login route ({$route})";
        }

        return null;
    }

    protected function loginRouteWithThrottle(): ?string
    {
        try {
            $routes = Route::getRoutes()->getRoutes();
        } catch (\Throwable) {
            return null;
        }

        foreach ($routes as $route) {
            if (! in_array('POST', $route->methods(), true)) {
                continue;
            }

            $isLogin = $route->getName() === config('free-email-auth.login_route', 'login')
                || in_array(trim($route->uri(), '/'), ['login', 'auth/login', 'signin', 'sign-in'], true);

            if (! $isLogin) {
                continue;
            }

            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && (str_starts_with($middleware, 'throttle')
                    || str_contains($middleware, 'ThrottleRequests'))) {
                    return 'POST /'.trim($route->uri(), '/');
                }
            }
        }

        return null;
    }
}
