<?php

namespace Dong\FreeEmailAuth\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class LoginCodeMail extends Mailable implements ShouldBeEncrypted
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $code,
        public string $ipAddress,
        public string $device,
        public int $expiresMinutes,
        public string $appName,
    ) {
    }

    public function build(): static
    {
        return $this
            ->subject(__('free-email-auth::messages.mail_subject', ['code' => $this->code, 'app' => $this->appName]))
            ->view('free-email-auth::emails.login-code')
            ->text('free-email-auth::emails.login-code-text');
    }
}
