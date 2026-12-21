<?php

namespace Dong\FreeEmailAuth\Tests\Feature;

use Dong\FreeEmailAuth\Limiter\LimiterDetector;
use Dong\FreeEmailAuth\Mail\LoginCodeMail;
use Dong\FreeEmailAuth\Mail\SecurityAlertMail;
use Dong\FreeEmailAuth\Tests\TestCase;
use Dong\FreeEmailAuth\TrustedIps;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Mail;

class LoginLimiterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config([
            'free-email-auth.limiter.mode' => 'package',
            'free-email-auth.alert.email' => 'owner@example.com',
        ]);
        app(LimiterDetector::class)->flush();
    }

    protected function failLogin(string $email = 'user@example.com', string $ip = '203.0.113.10')
    {
        return $this->fromIp($ip)->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0 Safari/537.36')
            ->post('/login', ['email' => $email, 'password' => 'wrong-password']);
    }

    public function test_limiter_blocks_after_five_failures_and_shows_the_wait(): void
    {
        $user = $this->makeUser();
        app(TrustedIps::class)->trust($user, 'web', '203.0.113.10');

        for ($i = 0; $i < 5; $i++) {
            $this->failLogin()->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        }

        // Even the right password is refused while blocked.
        $this->login('203.0.113.10')
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $message = session('errors')->first('email');
        $this->assertStringContainsString('Too many login attempts', $message);
        $this->assertMatchesRegularExpression('/\d+ (seconds|minutes)/', $message);

        // After the block period the user can sign in again.
        $this->travel(16)->minutes();
        $this->login('203.0.113.10')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_block_is_the_same_whether_or_not_the_email_exists(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->failLogin('nobody@example.com')
                ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        }

        $this->failLogin('nobody@example.com')->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('email'));
    }

    public function test_other_emails_are_not_blocked_by_one_email_block(): void
    {
        $user = $this->makeUser();
        app(TrustedIps::class)->trust($user, 'web', '203.0.113.10');

        for ($i = 0; $i < 5; $i++) {
            $this->failLogin('someone-else@example.com');
        }

        $this->login('203.0.113.10')->assertRedirect('/dashboard');
    }

    public function test_per_ip_limit_stops_one_ip_trying_many_emails(): void
    {
        config(['free-email-auth.limiter.ip_max_attempts' => 8]);

        for ($i = 0; $i < 8; $i++) {
            $this->failLogin("person{$i}@example.com");
        }

        $this->failLogin('fresh@example.com')->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('email'));

        // Another IP is not affected.
        $this->failLogin('fresh@example.com', '198.51.100.7')
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
    }

    public function test_owner_gets_an_alert_with_the_details_but_no_password(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->failLogin();
        }

        Mail::assertSent(SecurityAlertMail::class, function (SecurityAlertMail $mail) {
            $html = $mail->render();

            return $mail->hasTo('owner@example.com')
                && $mail->attemptedEmail === 'user@example.com'
                && $mail->ipAddress === '203.0.113.10'
                && $mail->attempts === 5
                && $mail->device === 'Chrome on Windows'
                && str_contains($html, 'user@example.com')
                && str_contains($html, '203.0.113.10')
                && ! str_contains($html, 'wrong-password');
        });
    }

    public function test_only_one_alert_per_block_period(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->failLogin();
        }

        Mail::assertSent(SecurityAlertMail::class, 1);

        // A new block after the period ends sends a new alert.
        $this->travel(16)->minutes();
        for ($i = 0; $i < 6; $i++) {
            $this->failLogin();
        }

        Mail::assertSent(SecurityAlertMail::class, 2);
    }

    public function test_alerts_are_capped_per_hour(): void
    {
        config(['free-email-auth.alert.max_per_hour' => 2]);

        foreach (['198.51.100.1', '198.51.100.2', '198.51.100.3', '198.51.100.4'] as $n => $ip) {
            for ($i = 0; $i < 5; $i++) {
                $this->failLogin("victim{$n}@example.com", $ip);
            }
        }

        Mail::assertSent(SecurityAlertMail::class, 2);
    }

    public function test_alert_is_sent_on_the_fifth_failure_not_before(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->failLogin();
        }
        Mail::assertNotSent(SecurityAlertMail::class);

        $this->failLogin()->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        Mail::assertSent(SecurityAlertMail::class, 1);
    }

    public function test_block_lasts_the_full_period_from_the_fifth_failure(): void
    {
        $user = $this->makeUser();
        app(TrustedIps::class)->trust($user, 'web', '203.0.113.10');

        // Four failures, then a long pause, then the fifth.
        for ($i = 0; $i < 4; $i++) {
            $this->failLogin();
        }
        $this->travel(14)->minutes();
        $this->failLogin();

        // Laravel's plain RateLimiter would let this through after 1 minute.
        $this->travel(5)->minutes();
        $this->login('203.0.113.10')->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('email'));
        $this->assertGuest();

        $this->travel(11)->minutes();
        $this->login('203.0.113.10')->assertRedirect('/dashboard');
    }

    public function test_warning_popup_is_shown_after_the_fifth_failure(): void
    {
        config(['free-email-auth.warning.contact' => 'dev@example.com']);

        for ($i = 0; $i < 4; $i++) {
            $this->failLogin()->assertSessionMissing('free-email-auth.attempt_warning');
            $this->get('/')->assertDontSee('fea-warning');
        }

        $this->failLogin()->assertSessionHas(
            'free-email-auth.attempt_warning',
            'You have made 5 failed login attempts. On attempt 6 you will be blocked by the system for 15 minutes. Please contact the developer. Contact: dev@example.com'
        );

        // The login page the browser is sent back to opens the popup.
        $this->get('/login')
            ->assertOk()
            ->assertSee('id="fea-warning"', false)
            ->assertSee('On attempt 6 you will be blocked by the system', false)
            ->assertSee('<form>login page</form>', false);

        // Only once.
        $this->get('/login')->assertDontSee('On attempt 6 you will be blocked', false);
    }

    public function test_warning_popup_reaches_inertia_through_the_errors(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $response = $this->fromIp('203.0.113.10')
                ->withHeader('X-Inertia', 'true')
                ->post('/login', ['email' => 'user@example.com', 'password' => 'wrong-password']);
        }

        $response->assertSessionHasErrors(['email', 'free_email_auth_warning']);
        $this->assertStringContainsString('On attempt 6', session('errors')->first('free_email_auth_warning'));
    }

    public function test_closed_popup_is_on_the_login_page_for_livewire_and_inertia(): void
    {
        $this->get('/login')->assertSee('id="fea-warning"', false)->assertSee('free-email-auth-warning', false);
        $this->get('/')->assertDontSee('fea-warning');
    }

    public function test_warning_popup_can_be_turned_off(): void
    {
        config(['free-email-auth.warning.enabled' => false]);

        for ($i = 0; $i < 5; $i++) {
            $this->failLogin();
        }

        $this->assertNull(session('free-email-auth.attempt_warning'));
        $this->get('/login')->assertDontSee('fea-warning');
        Mail::assertSent(SecurityAlertMail::class, 1);
    }

    public function test_existing_limiter_mode_still_blocks_and_alerts_at_five(): void
    {
        // For example a "throttle" middleware, which never fires Lockout.
        config(['free-email-auth.limiter.mode' => 'existing']);
        app(LimiterDetector::class)->flush();

        for ($i = 0; $i < 4; $i++) {
            $this->failLogin()->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        }
        Mail::assertNotSent(SecurityAlertMail::class);

        $this->failLogin()->assertSessionHas('free-email-auth.attempt_warning');
        Mail::assertSent(SecurityAlertMail::class, 1);

        $this->failLogin();
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('email'));
    }

    public function test_the_apps_own_lockout_event_also_triggers_one_alert(): void
    {
        config(['free-email-auth.limiter.mode' => 'existing']);
        app(LimiterDetector::class)->flush();

        for ($i = 0; $i < 3; $i++) {
            $this->failLogin();
        }

        // The app's own limiter (Breeze, Fortify, laravel/ui) fires Lockout.
        $this->fromIp('203.0.113.10')->get('/');
        request()->merge(['email' => 'user@example.com']);
        event(new Lockout(request()));
        event(new Lockout(request()));

        Mail::assertSent(SecurityAlertMail::class, 1);
        Mail::assertSent(SecurityAlertMail::class, fn ($mail) => $mail->attempts === 3);
    }

    public function test_auto_mode_uses_the_package_limiter_when_none_exists(): void
    {
        config(['free-email-auth.limiter.mode' => 'auto']);
        app(LimiterDetector::class)->flush();

        $this->assertSame('package', app(LimiterDetector::class)->mode());
    }

    public function test_auto_mode_detects_a_throttle_middleware_on_the_login_route(): void
    {
        config(['free-email-auth.limiter.mode' => 'auto']);
        \Illuminate\Support\Facades\Route::post('/login', fn () => 'x')->middleware(['web', 'throttle:5,1'])->name('login.store');
        app('router')->getRoutes()->refreshNameLookups();
        app(LimiterDetector::class)->flush();

        $this->assertSame('existing', app(LimiterDetector::class)->mode());
    }

    public function test_successful_login_clears_the_failures(): void
    {
        $user = $this->makeUser();
        app(TrustedIps::class)->trust($user, 'web', '203.0.113.10');

        for ($i = 0; $i < 4; $i++) {
            $this->failLogin();
        }

        $this->login('203.0.113.10')->assertRedirect('/dashboard');
        $this->post('/logout');

        for ($i = 0; $i < 4; $i++) {
            $this->failLogin()->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        }
        Mail::assertNotSent(SecurityAlertMail::class);
    }

    public function test_limiter_off_does_nothing(): void
    {
        config(['free-email-auth.limiter.mode' => 'off']);
        app(LimiterDetector::class)->flush();

        for ($i = 0; $i < 30; $i++) {
            $this->failLogin()->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        }

        Mail::assertNotSent(SecurityAlertMail::class);
    }
}
