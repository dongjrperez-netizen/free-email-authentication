<?php

namespace Dong\FreeEmailAuth\Console;

use Dong\FreeEmailAuth\Limiter\LimiterDetector;
use Dong\FreeEmailAuth\Support\CompatibilityCheck;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Finder\Finder;

/**
 * Prints what the package detected and anything that still needs setting up.
 * Written so both people and AI coding assistants can read the result.
 */
class DoctorCommand extends Command
{
    protected $signature = 'free-email-auth:doctor
        {--send-test= : Send a test email to this address through the configured mailer}';

    protected $description = 'Check the free-email-authentication setup: limiter detection, mail, alert address, queue and tables';

    protected int $problems = 0;

    public function handle(LimiterDetector $detector): int
    {
        $this->line('<options=bold>free-email-authentication doctor</>');
        $this->line('Laravel '.app()->version().', PHP '.PHP_VERSION);
        $this->newLine();

        $compatible = $this->compatibility();

        $this->section('Package');
        $this->check(config('free-email-auth.enabled'), 'Enabled', 'Disabled (FREE_EMAIL_AUTH_ENABLED=false)');
        $guards = (array) config('free-email-auth.guards', ['web']);
        foreach ($guards as $guard) {
            $driver = config("auth.guards.{$guard}.driver");
            $this->check($driver === 'session', "Guard \"{$guard}\" uses the session driver", "Guard \"{$guard}\" is not a session guard (driver: ".var_export($driver, true).'). Remove it from FREE_EMAIL_AUTH_GUARDS.');
        }

        $tables = config('free-email-auth.tables');
        $this->check(
            Schema::hasTable($tables['trusted_ips']) && Schema::hasTable($tables['login_codes']),
            'Database tables exist',
            'Database tables are missing. Run: php artisan migrate'
        );

        $this->section('Login limiter');
        $resolved = $detector->resolve();
        $this->info('  Mode: '.$resolved['mode'].' (setting: '.config('free-email-auth.limiter.mode').')');
        if ($resolved['mode'] !== 'off') {
            $this->info(sprintf(
                '  Rule: %d failed tries per email + IP sends the owner alert and shows the warning popup; attempt %d is blocked for %d minutes.',
                config('free-email-auth.limiter.max_attempts'),
                (int) config('free-email-auth.limiter.max_attempts') + 1,
                config('free-email-auth.limiter.decay_minutes')
            ));
            $this->info(sprintf(
                '  Per-IP limit: %d failed tries per IP, then a %d minute block.',
                config('free-email-auth.limiter.ip_max_attempts'),
                config('free-email-auth.limiter.ip_decay_minutes')
            ));
        }
        if ($resolved['mode'] === 'existing') {
            $this->info('  The app\'s own limiter was found and is kept: '.$resolved['existing'].'. Its Lockout event also triggers the owner alert.');
        }

        $store = config('cache.limiter') ?: config('cache.default');
        $driver = config("cache.stores.{$store}.driver");
        $this->check(
            ! in_array($driver, ['array', 'null', null], true),
            "Cache store for the limiter: {$store} ({$driver})",
            "The limiter's cache store \"{$store}\" uses the \"".var_export($driver, true).'" driver, which forgets every count after each request, so logins are never blocked. Set CACHE_STORE (Laravel 11+) or CACHE_DRIVER (Laravel 10) to file, database or redis.'
        );

        $hits = $this->scanForLimiters();
        if ($hits !== []) {
            $this->line('  Code that looks like login rate limiting:');
            foreach ($hits as $hit) {
                $this->line('    - '.$hit);
            }
            if ($resolved['mode'] === 'package') {
                $this->line('  Note: check the lines above. If they already limit failed logins, set FREE_EMAIL_AUTH_LIMITER=existing so the alert names that limiter.');
            }
        }

        $this->section('Mail');
        $mailer = (string) config('mail.default');
        $this->info('  Mailer: '.$mailer);
        if ($mailer === 'smtp') {
            $this->info('  SMTP host: '.config('mail.mailers.smtp.host').':'.config('mail.mailers.smtp.port'));
            $this->check((bool) config('mail.mailers.smtp.username'), 'MAIL_USERNAME is set', 'MAIL_USERNAME is empty');
            $this->check((bool) config('mail.mailers.smtp.password'), 'MAIL_PASSWORD is set', 'MAIL_PASSWORD is empty');
        } elseif (in_array($mailer, ['log', 'array'], true)) {
            $this->warn("  ! MAIL_MAILER={$mailer}: emails are not really sent.");
            $this->problems++;
        }
        $from = (string) config('mail.from.address');
        $this->check(
            $from !== '' && ! str_ends_with($from, '@example.com'),
            "From address: {$from} (it must be a verified sender in Brevo)",
            'MAIL_FROM_ADDRESS is empty or still an example address'
        );

        $alert = (string) config('free-email-auth.alert.email');
        $this->check($alert !== '', "SECURITY_ALERT_EMAIL: {$alert}", 'SECURITY_ALERT_EMAIL is not set, so owner alerts are not sent');

        $this->section('Queue');
        $queue = (string) config('queue.default');
        if ($queue === 'sync') {
            $this->info('  QUEUE_CONNECTION=sync: emails are sent during the request (works, but slower).');
        } else {
            $this->warn("  Note: QUEUE_CONNECTION={$queue}: emails (codes and owner alerts) wait in the queue until a worker runs. Keep \"php artisan queue:work\" running (Supervisor, Forge, a cron job), or set FREE_EMAIL_AUTH_QUEUE_MAIL=false to send them straight away.");
        }

        $this->section('Trusted proxies (real visitor IP)');
        foreach ($this->trustedProxyHints() as $line) {
            $this->line('  '.$line);
        }

        if ($to = $this->option('send-test')) {
            $this->section('Test email');
            try {
                Mail::raw('This is a test email from free-email-authentication. Your mail settings work.', function ($message) use ($to) {
                    $message->to($to)->subject('['.config('app.name').'] free-email-authentication test');
                });
                $this->info("  Sent to {$to}. Check the inbox and the spam folder.");
            } catch (\Throwable $e) {
                $this->error('  Sending failed: '.$e->getMessage());
                $this->problems++;
            }
        }

        $this->newLine();
        if (! $compatible) {
            $this->error('RESULT: NOT COMPATIBLE. Stop the installation and remove the package: composer remove dongjrperez/free-email-authentication');

            return self::FAILURE;
        }

        if ($this->problems === 0) {
            $this->info('No problems found.');

            return self::SUCCESS;
        }

        $this->warn("{$this->problems} item(s) need attention (marked with !).");

        return self::FAILURE;
    }

    /**
     * Can this package protect this app's login at all? Prints the reasons
     * and returns false when it cannot.
     */
    protected function compatibility(): bool
    {
        $this->section('Compatibility');

        $r = CompatibilityCheck::run(base_path(), app(), (array) config('free-email-auth.guards', ['web']));

        $this->info('  Login system: '.($r['login'] ? implode(', ', $r['login']) : 'not found'));

        foreach ($r['notes'] as $note) {
            $this->warn('  note: '.$note);
        }

        foreach ($r['blockers'] as $blocker) {
            $this->error('  NOT COMPATIBLE: '.$blocker);
        }

        if ($r['compatible']) {
            $this->info('  OK This app is compatible'.($r['notes'] !== [] ? ' (read the notes above)' : '').'.');
        }

        return $r['compatible'];
    }

    protected function section(string $title): void
    {
        $this->newLine();
        $this->line("<options=bold>{$title}</>");
    }

    protected function check(bool $ok, string $good, string $bad): void
    {
        if ($ok) {
            $this->info('  OK '.$good);

            return;
        }

        $this->warn('  ! '.$bad);
        $this->problems++;
    }

    /**
     * @return list<string>
     */
    protected function scanForLimiters(): array
    {
        $paths = array_filter([app_path(), base_path('routes')], 'is_dir');

        if ($paths === []) {
            return [];
        }

        $patterns = [
            'ensureIsNotRateLimited', 'ThrottlesLogins', 'RateLimiter::', 'throttle:', 'ThrottleRequests', 'tooManyAttempts',
        ];

        $hits = [];

        foreach ((new Finder())->files()->in($paths)->name('*.php') as $file) {
            foreach (file($file->getRealPath()) as $number => $line) {
                foreach ($patterns as $pattern) {
                    if (str_contains($line, $pattern)) {
                        $hits[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getRealPath()).':'.($number + 1).'  '.trim($line);
                        break;
                    }
                }
            }
        }

        return array_slice($hits, 0, 30);
    }

    /**
     * @return list<string>
     */
    protected function trustedProxyHints(): array
    {
        $lines = [];

        $l11 = base_path('bootstrap/app.php');
        if (is_file($l11) && str_contains((string) file_get_contents($l11), 'trustProxies')) {
            $lines[] = 'OK bootstrap/app.php calls trustProxies(...). Check that it lists your proxy or Cloudflare IP ranges.';
        }

        $l10 = app_path('Http/Middleware/TrustProxies.php');
        if (is_file($l10)) {
            $contents = (string) file_get_contents($l10);
            if (preg_match('/protected \$proxies\s*(=\s*[^;]+)?;/', $contents, $m)) {
                $lines[] = 'app/Http/Middleware/TrustProxies.php: $proxies '.trim($m[1] ?? '(not set)');
            }
        }

        if ($lines === []) {
            $lines[] = 'No trusted proxy setting found. If the site is behind Cloudflare, a load balancer or a reverse proxy, every visitor will look like the proxy IP. See the README section "Trusted proxies".';
        }

        return $lines;
    }
}
