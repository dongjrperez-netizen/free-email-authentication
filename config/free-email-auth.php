<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Master switch
    |--------------------------------------------------------------------------
    |
    | Set FREE_EMAIL_AUTH_ENABLED=false to turn every feature of this package
    | off without uninstalling it.
    |
    */

    'enabled' => env('FREE_EMAIL_AUTH_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Guards
    |--------------------------------------------------------------------------
    |
    | The session guards (from config/auth.php) that get the new-IP email code.
    | Most apps only use "web". Token guards (Sanctum tokens, Passport) are
    | ignored because they do not log in with a session.
    |
    */

    'guards' => array_filter(array_map('trim', explode(',', (string) env('FREE_EMAIL_AUTH_GUARDS', 'web')))),

    /*
    |--------------------------------------------------------------------------
    | User email column
    |--------------------------------------------------------------------------
    |
    | The attribute on your user model that holds the address the code is
    | sent to.
    |
    */

    'email_column' => env('FREE_EMAIL_AUTH_EMAIL_COLUMN', 'email'),

    /*
    |--------------------------------------------------------------------------
    | Verification code
    |--------------------------------------------------------------------------
    |
    | Codes are stored hashed, can be used once, and expire after
    | "expires_minutes". After "max_attempts" wrong tries the code is burned
    | and the user has to ask for a new one.
    |
    */

    'code' => [
        'length' => 6,
        'expires_minutes' => (int) env('FREE_EMAIL_AUTH_CODE_EXPIRES_MINUTES', 10),
        'max_attempts' => (int) env('FREE_EMAIL_AUTH_CODE_MAX_ATTEMPTS', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Resend limits
    |--------------------------------------------------------------------------
    |
    | "cooldown_seconds" is the wait between two resends. "max_per_window"
    | resends are allowed per user and IP every "window_minutes".
    |
    */

    'resend' => [
        'cooldown_seconds' => (int) env('FREE_EMAIL_AUTH_RESEND_COOLDOWN_SECONDS', 60),
        'max_per_window' => (int) env('FREE_EMAIL_AUTH_RESEND_MAX', 5),
        'window_minutes' => (int) env('FREE_EMAIL_AUTH_RESEND_WINDOW_MINUTES', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Trusted IP lifetime
    |--------------------------------------------------------------------------
    |
    | After a correct code the IP address is trusted for this user for this
    | many days. Logins from a trusted IP need no code.
    |
    */

    'trust_days' => (int) env('FREE_EMAIL_AUTH_TRUST_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Trust the IP a user registers from
    |--------------------------------------------------------------------------
    |
    | When true, a brand new user is not asked for a code right after signing
    | up: the IP they registered from is trusted.
    |
    */

    'trust_ip_on_registration' => env('FREE_EMAIL_AUTH_TRUST_ON_REGISTRATION', true),

    /*
    |--------------------------------------------------------------------------
    | Redirects
    |--------------------------------------------------------------------------
    |
    | "login_route" is the route name of your login page (used by the "Cancel"
    | link). "home" is where users go after a correct code when the app has no
    | "intended" URL saved.
    |
    */

    'login_route' => env('FREE_EMAIL_AUTH_LOGIN_ROUTE', 'login'),

    'home' => env('FREE_EMAIL_AUTH_HOME', '/dashboard'),

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    */

    'routes' => [
        'prefix' => env('FREE_EMAIL_AUTH_ROUTE_PREFIX', 'login/verify'),
        'middleware' => ['web'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Login limiter
    |--------------------------------------------------------------------------
    |
    | "mode" decides who blocks repeated failed logins:
    |   auto     - use the app's own limiter if one is found (Breeze,
    |              Fortify / Jetstream, laravel/ui, Filament, or a "throttle"
    |              middleware on the login route), otherwise use this
    |              package's limiter. Run "php artisan free-email-auth:doctor"
    |              to see what was found.
    |   existing - the app already has a limiter (for example a custom one the
    |              auto check cannot see). This package only adds the wider
    |              per-IP limit and the owner alert.
    |   package  - always use this package's per email + IP limiter.
    |   off      - no limiting and no alerts from this package.
    |
    | The per-IP limit ("ip_max_attempts") stops one IP address from trying
    | many different emails. It runs in every mode except "off".
    |
    */

    'limiter' => [
        'mode' => env('FREE_EMAIL_AUTH_LIMITER', 'auto'),
        'max_attempts' => (int) env('FREE_EMAIL_AUTH_MAX_ATTEMPTS', 5),
        'decay_minutes' => (int) env('FREE_EMAIL_AUTH_LOCKOUT_MINUTES', 15),
        'ip_max_attempts' => (int) env('FREE_EMAIL_AUTH_IP_MAX_ATTEMPTS', 20),
        'ip_decay_minutes' => (int) env('FREE_EMAIL_AUTH_IP_LOCKOUT_MINUTES', 15),

        // The login form field that holds the email or username, and the
        // field the "too many attempts" error is shown on.
        'username_field' => env('FREE_EMAIL_AUTH_USERNAME_FIELD', 'email'),
        'error_field' => env('FREE_EMAIL_AUTH_ERROR_FIELD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Owner alert
    |--------------------------------------------------------------------------
    |
    | When a login is blocked, one email goes to SECURITY_ALERT_EMAIL. Only one
    | alert is sent per block period for the same email or IP address, and at
    | most "max_per_hour" alerts are sent in total, so an attacker cannot
    | flood the inbox or use up your email sending limit. The attempted
    | password is never read or sent.
    |
    */

    'alert' => [
        'email' => env('SECURITY_ALERT_EMAIL'),
        'max_per_hour' => (int) env('FREE_EMAIL_AUTH_ALERTS_PER_HOUR', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mail
    |--------------------------------------------------------------------------
    |
    | When "queue" is true and your app has a real queue (QUEUE_CONNECTION is
    | not "sync"), emails are pushed to the queue. With the "sync" connection
    | they are sent straight away. The queued payload is encrypted.
    |
    */

    'mail' => [
        'queue' => env('FREE_EMAIL_AUTH_QUEUE_MAIL', true),
        'connection' => env('FREE_EMAIL_AUTH_QUEUE_CONNECTION'),
        'queue_name' => env('FREE_EMAIL_AUTH_QUEUE_NAME'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Database tables
    |--------------------------------------------------------------------------
    */

    'tables' => [
        'trusted_ips' => 'free_email_auth_trusted_ips',
        'login_codes' => 'free_email_auth_login_codes',
    ],

];
