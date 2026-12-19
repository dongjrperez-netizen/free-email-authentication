<?php

namespace Dong\FreeEmailAuth\Http\Controllers;

use Dong\FreeEmailAuth\LoginChallenge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VerifyLoginCodeController extends Controller
{
    public function __construct(protected LoginChallenge $challenge)
    {
    }

    public function show(Request $request): View|RedirectResponse
    {
        $pending = $this->challenge->pending($request);

        if ($pending === null) {
            return $this->toLogin(__('free-email-auth::messages.session_expired'));
        }

        $user = $this->challenge->pendingUser($pending);

        if ($user === null) {
            $this->challenge->clear($request);

            return $this->toLogin(__('free-email-auth::messages.session_expired'));
        }

        return view('free-email-auth::verify', [
            'maskedEmail' => $this->mask((string) $this->challenge->emailFor($user)),
            'codeLength' => (int) config('free-email-auth.code.length', 6),
            'expiresMinutes' => $this->challenge->expiresMinutes(),
            'resendWait' => $this->resendWait($pending),
            'cancelUrl' => route('free-email-auth.cancel'),
        ]);
    }

    public function verify(Request $request): RedirectResponse|JsonResponse
    {
        $pending = $this->challenge->pending($request);

        if ($pending === null) {
            return $this->toLogin(__('free-email-auth::messages.session_expired'));
        }

        $length = (int) config('free-email-auth.code.length', 6);
        $code = preg_replace('/\D/', '', (string) $request->input('code'));

        if (strlen($code) !== $length) {
            throw ValidationException::withMessages([
                'code' => __('free-email-auth::messages.code_format', ['length' => $length]),
            ]);
        }

        // Extra guard against guessing across many requests from one IP.
        $ipKey = 'free-email-auth:verify:'.$request->ip();

        if (RateLimiter::tooManyAttempts($ipKey, 20)) {
            throw ValidationException::withMessages([
                'code' => __('free-email-auth::messages.too_many_tries_wait', [
                    'minutes' => (int) ceil(RateLimiter::availableIn($ipKey) / 60),
                ]),
            ]);
        }

        RateLimiter::hit($ipKey, 600);

        $result = $this->challenge->check($pending, $code);

        if ($result !== 'ok') {
            throw ValidationException::withMessages([
                'code' => match ($result) {
                    'expired' => __('free-email-auth::messages.code_expired'),
                    'too_many' => __('free-email-auth::messages.code_too_many'),
                    default => __('free-email-auth::messages.code_invalid'),
                },
            ]);
        }

        $user = $this->challenge->pendingUser($pending);

        if ($user === null) {
            $this->challenge->clear($request);

            return $this->toLogin(__('free-email-auth::messages.session_expired'));
        }

        $this->challenge->complete($request, $pending, $user);

        if ($request->expectsJson()) {
            return response()->json(['verified' => true, 'redirect' => redirect()->intended(config('free-email-auth.home', '/'))->getTargetUrl()]);
        }

        return redirect()->intended(config('free-email-auth.home', '/'));
    }

    public function resend(Request $request): RedirectResponse|JsonResponse
    {
        $pending = $this->challenge->pending($request);

        if ($pending === null) {
            return $this->toLogin(__('free-email-auth::messages.session_expired'));
        }

        if (($wait = $this->resendWait($pending)) > 0) {
            throw ValidationException::withMessages([
                'code' => __('free-email-auth::messages.resend_wait', ['seconds' => $wait]),
            ]);
        }

        $key = 'free-email-auth:resend:'.$pending['guard'].'|'.$pending['user_id'].'|'.$request->ip();
        $max = max(1, (int) config('free-email-auth.resend.max_per_window', 5));

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ValidationException::withMessages([
                'code' => __('free-email-auth::messages.too_many_tries_wait', [
                    'minutes' => (int) ceil(RateLimiter::availableIn($key) / 60),
                ]),
            ]);
        }

        RateLimiter::hit($key, max(1, (int) config('free-email-auth.resend.window_minutes', 15)) * 60);

        $user = $this->challenge->pendingUser($pending);

        if ($user === null) {
            $this->challenge->clear($request);

            return $this->toLogin(__('free-email-auth::messages.session_expired'));
        }

        $this->challenge->sendNewCode($request, $user, $pending['guard']);

        $pending['last_sent_at'] = now()->getTimestamp();
        $pending['expires_at'] = now()->addMinutes($this->challenge->expiresMinutes())->getTimestamp();
        $request->session()->put(LoginChallenge::SESSION_KEY, $pending);

        if ($request->expectsJson()) {
            return response()->json(['sent' => true]);
        }

        return redirect()->route('free-email-auth.show')
            ->with('free_email_auth_status', __('free-email-auth::messages.code_resent'));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->challenge->clear($request);

        return $this->toLogin();
    }

    protected function resendWait(array $pending): int
    {
        $cooldown = max(0, (int) config('free-email-auth.resend.cooldown_seconds', 60));

        return max(0, ($pending['last_sent_at'] + $cooldown) - now()->getTimestamp());
    }

    protected function toLogin(?string $message = null): RedirectResponse
    {
        $route = (string) config('free-email-auth.login_route', 'login');
        $redirect = Route::has($route) ? redirect()->route($route) : redirect('/');

        return $message ? $redirect->withErrors(['email' => $message]) : $redirect;
    }

    protected function mask(string $email): string
    {
        if (! str_contains($email, '@')) {
            return $email;
        }

        [$name, $domain] = explode('@', $email, 2);
        $visible = mb_substr($name, 0, min(2, max(1, mb_strlen($name) - 1)));

        return $visible.str_repeat('*', max(1, mb_strlen($name) - mb_strlen($visible))).'@'.$domain;
    }
}
