<?php

namespace Dong\FreeEmailAuth;

use Dong\FreeEmailAuth\Mail\LoginCodeMail;
use Dong\FreeEmailAuth\Models\LoginCode;
use Dong\FreeEmailAuth\Support\UserAgent;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * Holds the state of a login that is waiting for its email code.
 *
 * The pending login lives in the session; the code itself lives hashed in the
 * database. The plain code only ever exists in the email.
 */
class LoginChallenge
{
    public const SESSION_KEY = 'free_email_auth.pending';

    public const REQUEST_FLAG = 'free_email_auth.challenged_guard';

    /** Set while this package itself logs the user in after a correct code. */
    protected bool $completing = false;

    public function __construct(protected TrustedIps $trustedIps)
    {
    }

    public function isCompleting(): bool
    {
        return $this->completing;
    }

    /**
     * Start a challenge: remember who is logging in and email them a code.
     */
    public function start(Request $request, Authenticatable $user, string $guard, bool $remember): void
    {
        $request->session()->put(self::SESSION_KEY, [
            'guard' => $guard,
            'user_id' => (string) $user->getAuthIdentifier(),
            'remember' => $remember,
            'ip' => (string) $request->ip(),
            'expires_at' => now()->addMinutes($this->expiresMinutes())->getTimestamp(),
            'last_sent_at' => now()->getTimestamp(),
        ]);

        $this->sendNewCode($request, $user, $guard);
    }

    /**
     * The pending login for this session, or null when there is none or it
     * has expired or the visitor's IP address changed.
     *
     * @return array{guard: string, user_id: string, remember: bool, ip: string, expires_at: int, last_sent_at: int}|null
     */
    public function pending(Request $request): ?array
    {
        if (! $request->hasSession()) {
            return null;
        }

        $pending = $request->session()->get(self::SESSION_KEY);

        if (! is_array($pending)) {
            return null;
        }

        if ($pending['expires_at'] < now()->getTimestamp() || $pending['ip'] !== (string) $request->ip()) {
            $this->clear($request);

            return null;
        }

        return $pending;
    }

    public function pendingUser(array $pending): ?Authenticatable
    {
        $provider = Auth::guard($pending['guard'])->getProvider();

        return $provider->retrieveById($pending['user_id']);
    }

    public function clear(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }
    }

    /**
     * Create a new code (burning any older one) and email it.
     */
    public function sendNewCode(Request $request, Authenticatable $user, string $guard): void
    {
        $userId = (string) $user->getAuthIdentifier();

        LoginCode::query()->where('guard', $guard)->where('user_id', $userId)->delete();

        $code = $this->generateCode();

        LoginCode::query()->create([
            'guard' => $guard,
            'user_id' => $userId,
            'ip_address' => (string) $request->ip(),
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes($this->expiresMinutes()),
        ]);

        $email = $this->emailFor($user);

        if ($email === null) {
            return;
        }

        $mail = new LoginCodeMail(
            code: $code,
            ipAddress: (string) $request->ip(),
            device: UserAgent::describe($request->userAgent()),
            expiresMinutes: $this->expiresMinutes(),
            appName: (string) config('app.name', 'Laravel'),
        );

        static::deliver($email, $mail);
    }

    /**
     * Check a code typed by the user.
     *
     * @return string One of: "ok", "invalid", "expired", "too_many"
     */
    public function check(array $pending, string $input): string
    {
        $record = LoginCode::query()
            ->where('guard', $pending['guard'])
            ->where('user_id', $pending['user_id'])
            ->whereNull('used_at')
            ->latest('id')
            ->first();

        if (! $record || $record->isExpired()) {
            return 'expired';
        }

        if ($record->attempts >= (int) config('free-email-auth.code.max_attempts', 5)) {
            return 'too_many';
        }

        if (! Hash::check($input, $record->code_hash)) {
            $record->increment('attempts');

            return $record->attempts >= (int) config('free-email-auth.code.max_attempts', 5)
                ? 'too_many'
                : 'invalid';
        }

        // Mark the code used in one atomic update so it can never be used twice,
        // even by two requests arriving at the same moment.
        $updated = LoginCode::query()
            ->whereKey($record->getKey())
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        return $updated === 1 ? 'ok' : 'expired';
    }

    /**
     * Trust the IP and log the user in for real.
     */
    public function complete(Request $request, array $pending, Authenticatable $user): void
    {
        $this->trustedIps->trust($user, $pending['guard'], $pending['ip'], $request->userAgent());

        $this->clear($request);

        $this->completing = true;

        try {
            Auth::guard($pending['guard'])->login($user, (bool) $pending['remember']);
        } finally {
            $this->completing = false;
        }

        $request->session()->regenerate();

        LoginCode::query()
            ->where('guard', $pending['guard'])
            ->where('user_id', $pending['user_id'])
            ->delete();
    }

    public function emailFor(Authenticatable $user): ?string
    {
        $column = (string) config('free-email-auth.email_column', 'email');

        $email = $user->{$column} ?? null;

        if (! $email && method_exists($user, 'getEmailForPasswordReset')) {
            $email = $user->getEmailForPasswordReset();
        }

        return $email ? (string) $email : null;
    }

    public function expiresMinutes(): int
    {
        return max(1, (int) config('free-email-auth.code.expires_minutes', 10));
    }

    protected function generateCode(): string
    {
        $length = max(4, (int) config('free-email-auth.code.length', 6));

        return str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
    }

    /**
     * Send through the queue when the app has a real one, otherwise right away.
     */
    public static function deliver(string $to, \Illuminate\Mail\Mailable $mail): void
    {
        $useQueue = (bool) config('free-email-auth.mail.queue', true);
        $connection = config('free-email-auth.mail.connection') ?: config('queue.default');

        if ($useQueue && $connection !== 'sync' && $connection !== null) {
            $mail->onConnection($connection);

            if ($queue = config('free-email-auth.mail.queue_name')) {
                $mail->onQueue($queue);
            }

            Mail::to($to)->queue($mail);

            return;
        }

        Mail::to($to)->send($mail);
    }
}
