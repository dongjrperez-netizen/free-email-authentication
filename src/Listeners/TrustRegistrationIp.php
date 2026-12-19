<?php

namespace Dong\FreeEmailAuth\Listeners;

use Dong\FreeEmailAuth\TrustedIps;
use Illuminate\Auth\Events\Registered;

class TrustRegistrationIp
{
    public function __construct(protected TrustedIps $trustedIps)
    {
    }

    public function handle(Registered $event): void
    {
        if (! config('free-email-auth.enabled', true) || ! config('free-email-auth.trust_ip_on_registration', true)) {
            return;
        }

        if (! app()->bound('request') || ! ($ip = app('request')->ip())) {
            return;
        }

        $guards = (array) config('free-email-auth.guards', ['web']);
        $default = (string) config('auth.defaults.guard', 'web');
        $guard = in_array($default, $guards, true) ? $default : ($guards[0] ?? $default);

        $this->trustedIps->trust($event->user, $guard, $ip, app('request')->userAgent());
    }
}
