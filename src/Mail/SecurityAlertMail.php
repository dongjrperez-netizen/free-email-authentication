<?php

namespace Dong\FreeEmailAuth\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to the site owner when a login is blocked. It never contains the
 * attempted password: the package never reads it.
 */
class SecurityAlertMail extends Mailable implements ShouldBeEncrypted
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $attemptedEmail,
        public string $ipAddress,
        public string $occurredAt,
        public string $occurredAtUtc,
        public string $device,
        public string $userAgent,
        public int $attempts,
        public int $blockMinutes,
        public string $blockType,
        public string $limiterName,
        public string $appName,
        public string $appUrl,
    ) {
    }

    public function build(): static
    {
        return $this
            ->subject(__('free-email-auth::messages.alert_subject', ['app' => $this->appName]))
            ->view('free-email-auth::emails.security-alert')
            ->text('free-email-auth::emails.security-alert-text');
    }
}
