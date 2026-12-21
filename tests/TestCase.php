<?php

namespace Dong\FreeEmailAuth\Tests;

use Dong\FreeEmailAuth\FreeEmailAuthServiceProvider;
use Dong\FreeEmailAuth\Tests\Fixtures\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [FreeEmailAuthServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('mail.default', 'array');
        $app['config']->set('queue.default', 'sync');
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/database');
    }

    /**
     * A tiny login system shaped like Laravel Breeze.
     */
    protected function defineRoutes($router): void
    {
        Route::middleware('web')->group(function () {
            Route::get('/login', fn () => '<!DOCTYPE html><html><body><form>login page</form></body></html>')->name('login');

            Route::post('/login', function (Request $request) {
                $credentials = $request->only('email', 'password');

                if (! Auth::attempt($credentials, $request->boolean('remember'))) {
                    throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
                }

                $request->session()->regenerate();

                return redirect()->intended('/dashboard');
            });

            Route::post('/logout', function (Request $request) {
                Auth::logout();
                $request->session()->invalidate();

                return redirect('/');
            });

            Route::get('/', fn () => 'home');

            Route::get('/dashboard', fn () => 'dashboard for '.Auth::user()->email)
                ->middleware('auth')
                ->name('dashboard');
        });
    }

    protected function makeUser(array $attributes = []): User
    {
        return User::query()->create(array_merge([
            'name' => 'Test User',
            'email' => 'user@example.com',
            'password' => Hash::make('secret-password'),
        ], $attributes));
    }

    protected function fromIp(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    protected function login(string $ip = '203.0.113.10', string $password = 'secret-password', bool $remember = false)
    {
        return $this->fromIp($ip)->post('/login', [
            'email' => 'user@example.com',
            'password' => $password,
            'remember' => $remember ? '1' : null,
        ]);
    }
}
