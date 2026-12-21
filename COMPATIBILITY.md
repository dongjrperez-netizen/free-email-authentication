# Supported projects

This page lists which Laravel projects **free-email-authentication** can protect, and which it cannot.

The package protects **browser logins that use Laravel's session guard**. It hooks Laravel's own auth events (`Attempting`, `Failed`, `Login`, `Lockout`), so it works with any login code that signs users in through Laravel's auth, without changing that code.

Not sure about your project? Run the read-only checker. It changes nothing and ends with `RESULT: COMPATIBLE` or `RESULT: NOT COMPATIBLE`:

```bash
curl -fsSL https://raw.githubusercontent.com/dongjrperez-netizen/free-email-authentication/main/bin/free-email-auth-check.php -o /tmp/free-email-auth-check.php
php /tmp/free-email-auth-check.php /path/to/your/project
```

---

## Versions

| Laravel | PHP | Supported |
|---|---|---|
| 12 | 8.2, 8.3, 8.4 | Yes |
| 11 | 8.2, 8.3, 8.4 | Yes (Laravel 11 no longer gets security fixes, so upgrading is recommended) |
| 10 | 8.1, 8.2, 8.3 | Yes (Laravel 10 no longer gets security fixes, so upgrading is recommended) |
| 9 or older | any | No |
| Not Laravel (plain PHP, WordPress, Symfony, CodeIgniter, …) | any | No |

All supported combinations are tested in CI on every change.

---

## Login setups

### Supported

| Login setup | How you can tell | Limiter |
|---|---|---|
| **Laravel Breeze** (Blade, Livewire, Inertia Vue/React) | `app/Http/Requests/Auth/LoginRequest.php` or `app/Livewire/Forms/LoginForm.php` | Keeps Breeze's own limiter, and adds the 5-try alert, popup and block |
| **Laravel Jetstream / Fortify** | `laravel/fortify` in `composer.json`, `config/fortify.php` | Keeps Fortify's limiter, and adds the 5-try alert, popup and block |
| **laravel/ui** (old Auth scaffolding) | `app/Http/Controllers/Auth/LoginController.php` using `AuthenticatesUsers` | Keeps `ThrottlesLogins`, and adds the 5-try alert, popup and block |
| **Filament** admin panel login | `filament/filament` in `composer.json` | Keeps Filament's limiter, and adds the 5-try alert, popup and block |
| **Custom login controller** using `Auth::attempt(...)`, `auth()->attempt(...)` or `Auth::guard('web')->attempt(...)` | Your own controller | Adds the 5-try alert, popup and block (a `throttle` middleware on the route is kept too) |
| **Custom login** that checks the password itself and then calls `Auth::login($user)` or `Auth::loginUsingId(...)` on a session guard | Your own controller | New-IP code works. The limiter, popup and alert only see failures that go through `Auth::attempt`, so switch to `Auth::attempt` (see below). |
| **"Remember me"** logins | Any of the above | A remember-me cookie used from a new IP is asked for a code too |
| **Socialite** (Google, GitHub, … login buttons) | `laravel/socialite` in `composer.json` | Social logins from a new IP are asked for a code too |
| **Sanctum SPA (cookie) login** | SPA on the same top-level domain, calling `Auth::attempt` through the `web` guard | Supported. The JSON response is `403` with `verification_required: true` and a `verify_url` |
| **Inertia** apps | `inertiajs/inertia-laravel` | Supported. Sent to the code page automatically |
| **Several session guards** (for example `web` and `admin`) | `config/auth.php` | Supported with `FREE_EMAIL_AUTH_GUARDS=web,admin` |

### Not supported in v1

| Login setup | Why | What happens |
|---|---|---|
| **API token login** (Sanctum `createToken`, for example a mobile app or a separate front end that stores a token) | The login returns a token instead of starting a session, so there is no session to pause while the code is checked | Not protected. If this is the only login, the checker says `NOT COMPATIBLE` |
| **Manual password check that returns a token**, for example `Hash::check($request->password, $user->password)` followed by `$user->createToken(...)` | Laravel's auth is never asked to log the user in, so no login event fires | Not protected. The checker says `NOT COMPATIBLE` when no session login is found |
| **JWT** (`tymon/jwt-auth`, `php-open-source-saver/jwt-auth`) | Token based, no session | Not protected |
| **Laravel Passport** (OAuth2 tokens) | Token based, no session | Not protected |
| **Outside login services** (Auth0, Okta, Firebase Auth, Cognito, Keycloak, SAML or SSO portals) | The password is checked outside your app | Not protected |
| **Session driver `array`** | It forgets the session after every request, so the code page cannot work | `NOT COMPATIBLE` |
| **Laravel 9 or older, or not a Laravel app** | Not supported | `NOT COMPATIBLE` |

> **API and token login support is not in v1.** It is a possible future addition: a separate "API mode" where the token login returns `verification_required` and a second endpoint exchanges the emailed code for the token. It is not built yet.

### Projects with both

Many projects have a browser login and an API token login. The package protects the **browser login** and ignores the token login. The checker prints a `note:` line about this and still says `COMPATIBLE`, because the browser login is protected.

---

## Making a custom login compatible

If your login checks the password by hand and logs in with `Auth::login`, it gets the new-IP code but not the limiter. Switching to `Auth::attempt` gives it both:

```php
// Before
$user = User::where('email', $request->email)->first();
if (! $user || ! Hash::check($request->password, $user->password)) {
    return back()->withErrors(['email' => 'These credentials do not match our records.']);
}
Auth::login($user, $request->boolean('remember'));

// After
if (! Auth::attempt($request->only('email', 'password'), $request->boolean('remember'))) {
    return back()->withErrors(['email' => 'These credentials do not match our records.']);
}
$request->session()->regenerate();
```

Only change login code if the project owner agrees. The README tells AI assistants not to rewrite login code without asking.

---

## Other requirements

| What | Needed |
|---|---|
| Database | Any database Laravel supports, for two small tables |
| Cache | A shared store (`database`, `redis`, `memcached`, or `file` on one server). Not `array` in production |
| Mail | Any SMTP account. The README covers Brevo step by step |
| Queue | Optional. Emails are queued when `QUEUE_CONNECTION` is not `sync` |
| Proxy | Behind Cloudflare or a load balancer, trusted proxies must be set so the real visitor IP is seen. See the README |
