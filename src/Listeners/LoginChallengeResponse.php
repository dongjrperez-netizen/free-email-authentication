<?php

namespace Dong\FreeEmailAuth\Listeners;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LoginChallengeResponse
{
    /**
     * Send the visitor to the code page in the way their front end expects:
     * JSON for API/SPA calls, a full page visit for Inertia, else a redirect.
     */
    public static function to(Request $request): Response
    {
        if ($request->header('X-Inertia')) {
            return response('', 409, ['X-Inertia-Location' => route('free-email-auth.show')]);
        }

        if ($request->expectsJson()) {
            return response()->json(static::json(), 403);
        }

        return redirect()->route('free-email-auth.show');
    }

    public static function json(): array
    {
        return [
            'message' => __('free-email-auth::messages.code_required'),
            'verification_required' => true,
            'verify_url' => route('free-email-auth.show'),
        ];
    }
}
