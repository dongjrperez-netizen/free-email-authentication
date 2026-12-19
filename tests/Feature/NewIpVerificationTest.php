<?php

namespace Dong\FreeEmailAuth\Tests\Feature;

use Dong\FreeEmailAuth\LoginChallenge;
use Dong\FreeEmailAuth\Mail\LoginCodeMail;
use Dong\FreeEmailAuth\Models\LoginCode;
use Dong\FreeEmailAuth\Models\TrustedIp;
use Dong\FreeEmailAuth\Tests\TestCase;
use Dong\FreeEmailAuth\TrustedIps;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class NewIpVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    protected function sentCode(): string
    {
        $code = null;

        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        return $code;
    }

    public function test_known_ip_logs_in_without_a_code(): void
    {
        $user = $this->makeUser();
        app(TrustedIps::class)->trust($user, 'web', '203.0.113.10');

        $this->login('203.0.113.10')->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        Mail::assertNothingSent();
    }

    public function test_new_ip_needs_a_code_and_is_not_logged_in(): void
    {
        $this->makeUser();

        $this->login('203.0.113.10')->assertRedirect(route('free-email-auth.show'));

        $this->assertGuest();
        Mail::assertSent(LoginCodeMail::class, fn (LoginCodeMail $mail) => $mail->hasTo('user@example.com')
            && $mail->ipAddress === '203.0.113.10'
            && preg_match('/^\d{6}$/', $mail->code) === 1);

        // The code is stored hashed, never in plain text.
        $record = LoginCode::query()->sole();
        $this->assertNotSame($this->sentCode(), $record->code_hash);
        $this->assertTrue(Hash::check($this->sentCode(), $record->code_hash));

        // Pages that need login send the visitor back to the code page.
        $this->fromIp('203.0.113.10')->get('/dashboard')->assertRedirect(route('free-email-auth.show'));
        $this->fromIp('203.0.113.10')->get(route('free-email-auth.show'))->assertOk()->assertSee('us**@example.com', false);
    }

    public function test_correct_code_logs_in_and_trusts_the_ip(): void
    {
        $user = $this->makeUser();

        $this->login('203.0.113.10');
        $code = $this->sentCode();

        $this->fromIp('203.0.113.10')
            ->post(route('free-email-auth.verify'), ['code' => $code])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('free_email_auth_trusted_ips', ['user_id' => (string) $user->id, 'ip_address' => '203.0.113.10']);
        $this->assertSame(0, LoginCode::query()->count());

        // Next login from the same IP needs no code.
        $this->post('/logout');
        $this->login('203.0.113.10')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_code_is_rejected(): void
    {
        $this->makeUser();
        $this->login('203.0.113.10');
        $code = $this->sentCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->fromIp('203.0.113.10')
            ->from(route('free-email-auth.show'))
            ->post(route('free-email-auth.verify'), ['code' => $wrong])
            ->assertRedirect(route('free-email-auth.show'))
            ->assertSessionHasErrors(['code' => __('free-email-auth::messages.code_invalid')]);

        $this->assertGuest();
        $this->assertSame(1, LoginCode::query()->sole()->attempts);
    }

    public function test_code_is_burned_after_too_many_wrong_tries(): void
    {
        $this->makeUser();
        $this->login('203.0.113.10');
        $code = $this->sentCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->fromIp('203.0.113.10')->post(route('free-email-auth.verify'), ['code' => $wrong]);
        }

        $this->fromIp('203.0.113.10')
            ->post(route('free-email-auth.verify'), ['code' => $code])
            ->assertSessionHasErrors(['code' => __('free-email-auth::messages.code_too_many')]);

        $this->assertGuest();
    }

    public function test_expired_code_is_rejected(): void
    {
        $this->makeUser();
        $this->login('203.0.113.10');
        $code = $this->sentCode();

        $this->travel(11)->minutes();

        $this->fromIp('203.0.113.10')
            ->post(route('free-email-auth.verify'), ['code' => $code])
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_expired_code_is_rejected_even_if_the_session_is_still_open(): void
    {
        $this->makeUser();
        $this->login('203.0.113.10');
        $code = $this->sentCode();

        LoginCode::query()->update(['expires_at' => now()->subSecond()]);

        $this->fromIp('203.0.113.10')
            ->post(route('free-email-auth.verify'), ['code' => $code])
            ->assertSessionHasErrors(['code' => __('free-email-auth::messages.code_expired')]);

        $this->assertGuest();
    }

    public function test_a_code_can_only_be_used_once(): void
    {
        $user = $this->makeUser();
        $this->login('203.0.113.10');
        $code = $this->sentCode();

        $pending = session(LoginChallenge::SESSION_KEY);
        $challenge = app(LoginChallenge::class);

        $this->assertSame('ok', $challenge->check($pending, $code));
        $this->assertSame('expired', $challenge->check($pending, $code));
    }

    public function test_code_from_another_ip_is_not_accepted(): void
    {
        $this->makeUser();
        $this->login('203.0.113.10');
        $code = $this->sentCode();

        $this->fromIp('198.51.100.7')
            ->post(route('free-email-auth.verify'), ['code' => $code])
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_trust_expires_after_the_configured_days(): void
    {
        $user = $this->makeUser();
        app(TrustedIps::class)->trust($user, 'web', '203.0.113.10');

        $this->travel(31)->days();

        $this->login('203.0.113.10')->assertRedirect(route('free-email-auth.show'));
        $this->assertGuest();
    }

    public function test_wrong_password_never_sends_a_code(): void
    {
        $this->makeUser();

        $this->login('203.0.113.10', 'wrong-password')->assertSessionHasErrors('email');

        Mail::assertNothingSent();
        $this->assertSame(0, LoginCode::query()->count());
    }

    public function test_resend_has_a_cooldown_and_sends_a_new_code(): void
    {
        $this->makeUser();
        $this->login('203.0.113.10');
        $first = $this->sentCode();

        $this->fromIp('203.0.113.10')
            ->post(route('free-email-auth.resend'))
            ->assertSessionHasErrors('code');
        Mail::assertSentCount(1);

        $this->travel(61)->seconds();

        $this->fromIp('203.0.113.10')
            ->post(route('free-email-auth.resend'))
            ->assertRedirect(route('free-email-auth.show'));
        Mail::assertSentCount(2);

        // Only the newest code is stored.
        $this->assertSame(1, LoginCode::query()->count());
    }

    public function test_resend_is_limited_per_window(): void
    {
        $this->makeUser();
        $this->login('203.0.113.10');

        for ($i = 0; $i < 5; $i++) {
            $this->travel(61)->seconds();
            $this->fromIp('203.0.113.10')->post(route('free-email-auth.resend'))->assertSessionHasNoErrors();
        }

        $this->travel(61)->seconds();
        $this->fromIp('203.0.113.10')->post(route('free-email-auth.resend'))->assertSessionHasErrors('code');

        Mail::assertSentCount(6);
    }

    public function test_remember_me_cookie_from_a_new_ip_is_challenged(): void
    {
        $user = $this->makeUser(['remember_token' => 'remember-token-value']);
        $recaller = $user->id.'|remember-token-value|'.$user->password;

        $this->fromIp('198.51.100.7')
            ->withCookie(auth()->guard('web')->getRecallerName(), $recaller)
            ->get('/dashboard')
            ->assertRedirect(route('free-email-auth.show'));

        $this->assertGuest();
        Mail::assertSent(LoginCodeMail::class);
        // The user's remember token is not cycled, so other devices stay signed in.
        $this->assertSame('remember-token-value', $user->fresh()->remember_token);
    }

    public function test_registration_ip_is_trusted(): void
    {
        $user = $this->makeUser();

        $this->fromIp('203.0.113.10')->get('/');
        event(new Registered($user));

        $this->assertSame(1, TrustedIp::query()->count());
    }

    public function test_cancel_clears_the_pending_login(): void
    {
        $this->makeUser();
        $this->login('203.0.113.10');

        $this->fromIp('203.0.113.10')->post(route('free-email-auth.cancel'))->assertRedirect(route('login'));
        $this->assertNull(session(LoginChallenge::SESSION_KEY));
    }

    public function test_code_email_goes_through_the_queue_when_one_is_configured(): void
    {
        config(['queue.default' => 'database']);
        $this->makeUser();

        $this->login('203.0.113.10')->assertRedirect(route('free-email-auth.show'));

        Mail::assertQueued(LoginCodeMail::class, fn (LoginCodeMail $mail) => $mail->hasTo('user@example.com'));
        Mail::assertNotSent(LoginCodeMail::class);
    }

    public function test_json_and_inertia_logins_get_the_right_kind_of_redirect(): void
    {
        $this->makeUser();

        $this->fromIp('203.0.113.10')
            ->postJson('/login', ['email' => 'user@example.com', 'password' => 'secret-password'])
            ->assertStatus(403)
            ->assertJson(['verification_required' => true, 'verify_url' => route('free-email-auth.show')]);
        $this->assertGuest();

        $this->fromIp('203.0.113.10')
            ->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
            ->post('/login', ['email' => 'user@example.com', 'password' => 'secret-password'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('free-email-auth.show'));
        $this->assertGuest();
    }
}
