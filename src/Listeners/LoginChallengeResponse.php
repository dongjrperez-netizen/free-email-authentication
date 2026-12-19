<?php

namespace Dong\FreeEmailAuth\Listeners;

class LoginChallengeResponse
{
    public static function json(): array
    {
        return [
            'message' => __('free-email-auth::messages.code_required'),
            'verification_required' => true,
            'verify_url' => route('free-email-auth.show'),
        ];
    }
}
