<?php

/**
 * free-email-authentication: compatibility check.
 *
 * Run this BEFORE installing the package. It only reads files and never
 * changes anything in the project.
 *
 *     php free-email-auth-check.php /path/to/your/laravel/project
 *
 * The last line is either "RESULT: COMPATIBLE" or "RESULT: NOT COMPATIBLE".
 * Exit code 0 means compatible, 1 means not compatible.
 *
 * The same check also runs inside "php artisan free-email-auth:doctor".
 */

namespace Dong\FreeEmailAuth\Support {

    if (! class_exists(CompatibilityCheck::class, false)) {
        class CompatibilityCheck
        {
            public const SUPPORTED_LARAVEL = [10, 11, 12];

            /**
             * @param  object|null  $app  A booted Laravel application, or null.
             * @return array{compatible: bool, blockers: list<string>, notes: list<string>, login: list<string>, laravel: string|null}
             */
            public static function run(string $basePath, ?object $app = null, array $guards = ['web']): array
            {
                $basePath = rtrim($basePath, '/\\');
                $blockers = [];
                $notes = [];
                $login = [];
                $laravel = null;

                if (! is_file($basePath.'/artisan') || ! is_file($basePath.'/composer.json')) {
                    return self::result(false, ['This folder is not a Laravel project (no artisan or composer.json file).'], [], [], null);
                }

                $composer = json_decode((string) file_get_contents($basePath.'/composer.json'), true) ?: [];
                if (! isset($composer['require']['laravel/framework'])) {
                    return self::result(false, ['composer.json does not require laravel/framework, so this is not a Laravel app.'], [], [], null);
                }

                $laravel = $app && method_exists($app, 'version') ? $app->version() : self::lockedVersion($basePath, 'laravel/framework');

                if ($laravel === null) {
                    $blockers[] = 'Could not find the installed Laravel version. Run "composer install" first, then run this check again.';
                } else {
                    $major = (int) explode('.', ltrim($laravel, 'v'))[0];
                    if (! in_array($major, self::SUPPORTED_LARAVEL, true)) {
                        $blockers[] = "Laravel {$laravel} is not supported. Supported versions: ".implode(', ', self::SUPPORTED_LARAVEL).'.';
                    }
                    $minPhp = $major >= 11 ? '8.2.0' : '8.1.0';
                    if (version_compare(PHP_VERSION, $minPhp, '<')) {
                        $blockers[] = 'PHP '.PHP_VERSION." is too old. This Laravel version needs PHP {$minPhp} or newer.";
                    }
                }

                if ($app && function_exists('config')) {
                    $sessionGuards = array_filter($guards, fn ($g) => config("auth.guards.{$g}.driver") === 'session');
                    if ($sessionGuards === []) {
                        $blockers[] = 'None of the guards ('.implode(', ', $guards).') uses the "session" driver. This package protects browser logins that use Laravel sessions only.';
                    }
                    if (in_array(config('session.driver'), ['array', null], true)) {
                        $blockers[] = 'SESSION_DRIVER is "'.config('session.driver').'", which forgets everything after each request, so the code page cannot work.';
                    }
                } else {
                    $auth = @file_get_contents($basePath.'/config/auth.php');
                    if ($auth !== false && ! str_contains($auth, "'session'")) {
                        $blockers[] = 'config/auth.php has no "session" guard. This package protects browser logins that use Laravel sessions only.';
                    }
                }

                $packages = self::lockedPackages($basePath);
                $has = fn (string $name) => isset($packages[$name]);

                if ($has('laravel/jetstream')) {
                    $login[] = 'Jetstream (Fortify)';
                } elseif ($has('laravel/fortify')) {
                    $login[] = 'Laravel Fortify';
                }
                if (is_file($basePath.'/app/Http/Requests/Auth/LoginRequest.php') || is_file($basePath.'/app/Livewire/Forms/LoginForm.php')) {
                    $login[] = 'Laravel Breeze';
                }
                if ($has('laravel/ui') && is_file($basePath.'/app/Http/Controllers/Auth/LoginController.php')) {
                    $login[] = 'laravel/ui';
                }
                if ($has('filament/filament')) {
                    $login[] = 'Filament';
                }

                $usesAuth = false;
                $usesTokens = false;
                foreach (self::phpFiles([$basePath.'/app', $basePath.'/routes']) as $file) {
                    $code = (string) @file_get_contents($file);
                    if (preg_match('/(Auth::|auth\(\)->|guard\([^)]*\)->)(attempt|login|loginUsingId)\s*\(/', $code)) {
                        $usesAuth = true;
                    }
                    if (str_contains($code, '->createToken(')) {
                        $usesTokens = true;
                    }
                }

                if ($login === [] && $usesAuth) {
                    $login[] = "custom login code using Laravel's auth";
                }

                if ($login === []) {
                    $blockers[] = "No login code using Laravel's auth was found (Auth::attempt, Auth::login, Breeze, Fortify/Jetstream, laravel/ui or Filament). "
                        .'If the site logs in with JWT, API tokens only, Passport, or an outside login service, this package cannot protect it.';
                }

                if ($usesTokens) {
                    $notes[] = 'The app creates API tokens (createToken). Logins that only return an API token, such as a mobile app login, are not covered. Browser logins are.';
                }
                if ($has('tymon/jwt-auth') || $has('php-open-source-saver/jwt-auth')) {
                    $notes[] = 'A JWT package is installed. JWT logins are not covered. Browser logins with sessions are.';
                }
                if ($has('laravel/socialite')) {
                    $notes[] = 'Socialite is installed. Social logins from a new IP will also be asked for an email code.';
                }

                return self::result($blockers === [], $blockers, $notes, $login, $laravel);
            }

            protected static function result(bool $ok, array $blockers, array $notes, array $login, ?string $laravel): array
            {
                return ['compatible' => $ok, 'blockers' => $blockers, 'notes' => $notes, 'login' => $login, 'laravel' => $laravel];
            }

            protected static function lockedPackages(string $basePath): array
            {
                $lock = json_decode((string) @file_get_contents($basePath.'/composer.lock'), true) ?: [];
                $packages = [];
                foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $package) {
                    $packages[$package['name']] = $package['version'] ?? null;
                }

                return $packages;
            }

            protected static function lockedVersion(string $basePath, string $name): ?string
            {
                $version = self::lockedPackages($basePath)[$name] ?? null;

                return $version ? ltrim($version, 'v') : null;
            }

            /**
             * @return \Generator<string>
             */
            protected static function phpFiles(array $dirs): \Generator
            {
                foreach ($dirs as $dir) {
                    if (! is_dir($dir)) {
                        continue;
                    }
                    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
                    foreach ($iterator as $file) {
                        if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                            yield $file->getPathname();
                        }
                    }
                }
            }
        }
    }
}

namespace {

    if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
        $base = realpath($argv[1] ?? getcwd()) ?: ($argv[1] ?? getcwd());
        $app = null;

        // Boot the app read-only so the real config is used. If that fails,
        // fall back to reading the files.
        if (is_file($base.'/vendor/autoload.php') && is_file($base.'/bootstrap/app.php')) {
            try {
                require $base.'/vendor/autoload.php';
                $app = require $base.'/bootstrap/app.php';
                $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            } catch (\Throwable $e) {
                $app = null;
                fwrite(STDOUT, 'note: could not boot the app ('.$e->getMessage()."), checking files only.\n");
            }
        }

        $guards = $app ? array_filter(array_map('trim', explode(',', (string) (getenv('FREE_EMAIL_AUTH_GUARDS') ?: 'web')))) : ['web'];
        $r = \Dong\FreeEmailAuth\Support\CompatibilityCheck::run($base, $app, $guards);

        echo "free-email-authentication compatibility check\n";
        echo 'Project: '.$base."\n";
        echo 'Laravel: '.($r['laravel'] ?? 'unknown').', PHP '.PHP_VERSION."\n";
        echo 'Login system: '.($r['login'] ? implode(', ', $r['login']) : 'not found')."\n";
        foreach ($r['notes'] as $note) {
            echo "note: {$note}\n";
        }
        foreach ($r['blockers'] as $blocker) {
            echo "NOT COMPATIBLE: {$blocker}\n";
        }
        echo $r['compatible']
            ? "RESULT: COMPATIBLE\n"
            : "RESULT: NOT COMPATIBLE. Stop here. Do not install the package or change any file in this project.\n";

        exit($r['compatible'] ? 0 : 1);
    }
}
