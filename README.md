# free-email-authentication

Login protection for an existing Laravel 10, 11 or 12 website. It sends emails through any SMTP provider, and these steps are written for [Brevo](https://www.brevo.com).

1. **Email code for new IP addresses.** If a user signs in with the right email and password from an IP address they have not verified before, the login is paused and a 6-digit code is emailed to them. They are only signed in after typing the correct code. That IP is then trusted for 30 days (configurable). Logins from trusted IPs work as before.
2. **Login limiter.** After **5 failed tries for the same email + IP**, three things happen at once: the owner alert is sent, a **warning popup** tells the user "You have made 5 failed login attempts. On attempt 6 you will be blocked by the system for 15 minutes. Please contact the developer.", and the next try (the 6th) is refused for 15 minutes, even with the right password. The 15 minutes count from the 5th failure. This rule works the same whether or not the site already has a limiter: an existing one (Breeze, Fortify/Jetstream, laravel/ui, Filament, or a `throttle` middleware) is kept as it is and is not modified. A wider per-IP limit stops one IP from trying many emails. Users are told how long to wait.
3. **Owner alert.** On the 5th failed try, `SECURITY_ALERT_EMAIL` gets one email with the attempted email, IP address, date and time, browser/device and number of attempts. It never contains the password. Only one alert is sent per block period, with an hourly cap, so nobody can flood the inbox or use up the email quota.

It does **not** replace your login code. It hooks into Laravel's own auth events (`Attempting`, `Failed`, `Login`, `Lockout`), so it works with Breeze, Jetstream/Fortify, laravel/ui, Filament, Livewire, Inertia and custom controllers that use `Auth::attempt()` or `Auth::login()`.

**See [COMPATIBILITY.md](COMPATIBILITY.md) for the full list of supported and unsupported projects.** API token logins (Sanctum `createToken`, JWT, Passport) are not supported in v1.

---

## For AI coding assistants: read this first

You were probably given only this repository link and asked to install it into the user's existing Laravel project. Follow the **Installation** steps below **in order**, exactly as written. Rules:

1. **Run the compatibility check (Step 1) before anything else.** If it prints `RESULT: NOT COMPATIBLE`, **stop**. Do not run Composer, do not edit, create or delete any file in the project. Tell the user the exact reasons it printed and that this package cannot be used in their project.
2. **Do not overwrite or rewrite the user's code.** This package needs no changes to login controllers, requests, routes or views. Only edit the files this README names, and only by adding lines. Never delete existing lines. Never replace an existing rate limiter.
3. **Inspect before you change.** Before each edit, read the file and look for an existing setting (for example an existing `trustProxies` call or `TrustProxies` middleware). If one exists, keep it and only add what is missing.
4. **Ask the user for any missing information** instead of guessing: the owner alert email, the Brevo SMTP login and key, the verified sender address, the website's domain, and whether the site is behind Cloudflare, a load balancer or a reverse proxy. Never invent values. Never paste real keys into any file except `.env`.
5. **Never commit `.env`** or any real key. Only `.env.example` may contain placeholder values.
6. If any command fails, read the **Troubleshooting** section before changing anything else.
7. At the end, go through the **Final checklist** and report each item's result to the user.

---

## Requirements

| What | Version |
|---|---|
| PHP | 8.1+ for Laravel 10, 8.2+ for Laravel 11 and 12 |
| Laravel | 10, 11 or 12 |
| Login | A browser login using a Laravel **session** guard (the default `web` guard) |
| Database | Any database Laravel supports (MySQL, MariaDB, PostgreSQL, SQLite, SQL Server) |
| Cache | Any shared cache store (`database`, `redis`, `memcached`, `file` on a single server). Not `array` in production. |
| Mail | An SMTP account. This guide uses Brevo (free plan works). |
| Queue | Optional. If `QUEUE_CONNECTION` is not `sync`, emails are queued. |

**Not covered:** logins that only return an API token (mobile apps with Sanctum tokens, Passport, JWT) and logins through an outside login service. The compatibility check tells you if that is all the site has. Full list: [COMPATIBILITY.md](COMPATIBILITY.md).

---

## Installation

Run every command from the root folder of the user's Laravel project (the folder that contains `artisan`).

### Step 1. Check compatibility (changes nothing)

Download the checker to a temporary folder **outside** the project and run it against the project:

```bash
curl -fsSL https://raw.githubusercontent.com/dongjrperez-netizen/free-email-authentication/main/bin/free-email-auth-check.php -o /tmp/free-email-auth-check.php
php /tmp/free-email-auth-check.php "$(pwd)"
```

On Windows PowerShell:

```powershell
Invoke-WebRequest https://raw.githubusercontent.com/dongjrperez-netizen/free-email-authentication/main/bin/free-email-auth-check.php -OutFile $env:TEMP\free-email-auth-check.php
php $env:TEMP\free-email-auth-check.php (Get-Location).Path
```

The script only reads files. Its last line is one of:

- `RESULT: COMPATIBLE`: continue with Step 2. Show the user any `note:` lines.
- `RESULT: NOT COMPATIBLE`: **stop the installation here.** Do not change anything in the project. Tell the user every `NOT COMPATIBLE:` reason it printed.

### Step 2. Look at the existing login system and limiter (changes nothing)

Read these files if they exist, so you understand the current setup. Do not modify them.

- `app/Http/Requests/Auth/LoginRequest.php` or `app/Livewire/Forms/LoginForm.php` (Breeze; already has a limiter)
- `config/fortify.php` and `app/Providers/FortifyServiceProvider.php` (Fortify/Jetstream; already has a limiter)
- `app/Http/Controllers/Auth/LoginController.php` (laravel/ui; already has a limiter through `ThrottlesLogins`)
- Any custom login controller, and `routes/web.php` / `routes/auth.php` (look for `throttle` middleware on the login route)
- `config/auth.php` (guards; the browser guard is usually `web`)
- `bootstrap/app.php` (Laravel 11/12) or `app/Http/Middleware/TrustProxies.php` (Laravel 10)

Write down:

1. Which login system is used.
2. Whether failed logins are already rate limited, and where. Search the project for `RateLimiter::`, `ThrottlesLogins`, `throttle:` and `tooManyAttempts`.
3. The form field name for the email. It is usually `email`. Breeze Livewire uses `form.email`.
4. The URL users land on after login. It is usually `/dashboard` or `/home`.

### Step 3. Ask the user for the missing information

Ask for everything below in one message, and wait for the answers:

1. The email address that should receive security alerts (`SECURITY_ALERT_EMAIL`).
2. Their Brevo **SMTP login** and **SMTP key**. If they don't have them yet, give them the section [Get your Brevo SMTP login and key](#get-your-brevo-smtp-login-and-key).
3. The **sender address** emails should come from, which must be verified in Brevo. See [Verify a sender in Brevo](#verify-a-sender-in-brevo).
4. Whether the website runs behind **Cloudflare**, a **load balancer**, or a **reverse proxy** (Nginx in front of PHP-FPM on the same server does not count). See [Trusted proxies](#trusted-proxies-get-the-real-visitor-ip).
5. If Step 2 found a custom limiter the package cannot detect, confirm with the user that it limits failed logins.
6. Optional: an email address or phone number the warning popup should show as the developer contact (`FREE_EMAIL_AUTH_DEVELOPER_CONTACT`). If they have none, leave it empty.

### Step 4. Install the package from GitHub

```bash
composer config repositories.free-email-authentication vcs https://github.com/dongjrperez-netizen/free-email-authentication
composer require dongjrperez/free-email-authentication:^1.0
```

If Composer says no matching version is found (no release is tagged yet), use the main branch instead:

```bash
composer require dongjrperez/free-email-authentication:dev-main
```

The service provider is registered automatically by Laravel package discovery. Do not add it to `config/app.php` or `bootstrap/providers.php`.

### Step 5. Add the `.env` variables

Open `.env` and **add** these lines. Do not remove existing lines. If a `MAIL_` variable already exists, change its value instead of adding a duplicate. Use the user's real answers from Step 3.

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME=<Brevo SMTP login, for example 1a2b3c001@smtp-brevo.com>
MAIL_PASSWORD=<Brevo SMTP key>
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=<verified sender, for example no-reply@example.com>
MAIL_FROM_NAME="${APP_NAME}"

SECURITY_ALERT_EMAIL=<owner email>

FREE_EMAIL_AUTH_LIMITER=auto
FREE_EMAIL_AUTH_HOME=<path users land on after login, for example /dashboard>
```

On Laravel 11 and 12, `MAIL_ENCRYPTION` is replaced by `MAIL_SCHEME`. Port 587 upgrades to TLS on its own, so leave `MAIL_SCHEME` unset (or `smtp`). For port 465 set `MAIL_SCHEME=smtps`.

Then set these only if they apply:

| Variable | Set it when |
|---|---|
| `FREE_EMAIL_AUTH_LIMITER=existing` | Step 2 found a custom limiter that the auto check cannot see (only changes the limiter name in the alert email; the 5-try rule runs either way) |
| `FREE_EMAIL_AUTH_DEVELOPER_CONTACT=...` | The user wants the warning popup to say how to reach the developer (an email address or phone number). Ask the user for it in Step 3. |
| `FREE_EMAIL_AUTH_USERNAME_FIELD=username` | The login form field is not `email` |
| `FREE_EMAIL_AUTH_ERROR_FIELD=form.email` | Breeze Livewire, or any form whose error key differs from the field name |
| `FREE_EMAIL_AUTH_EMAIL_COLUMN=...` | The users table stores the email in a column not called `email` |
| `FREE_EMAIL_AUTH_GUARDS=web,admin` | More than one session guard should be protected |
| `FREE_EMAIL_AUTH_LOGIN_ROUTE=...` | The login page route is not named `login` |

Add the same variable names with placeholder values (never real keys) to the project's `.env.example` if it has one. The full list with defaults is in this repository's [.env.example](.env.example).

### Step 6. Run the migration

```bash
php artisan migrate
```

This creates two tables: `free_email_auth_trusted_ips` and `free_email_auth_login_codes`. No existing table is changed.

### Step 7. Set trusted proxies if the site is behind a proxy

Skip this step if the answer to Step 3, question 4 was "no proxy". Otherwise follow [Trusted proxies](#trusted-proxies-get-the-real-visitor-ip). Without it, every visitor appears to have the proxy's IP, so one verified IP would trust everyone and one attacker would block everyone.

### Step 8. Run the doctor

```bash
php artisan config:clear
php artisan free-email-auth:doctor --send-test=<owner email>
```

- If it prints `RESULT: NOT COMPATIBLE`, run `composer remove dongjrperez/free-email-authentication`, undo the `.env` lines from Step 5, and tell the user why. Do not continue.
- Fix every line marked `!`, then run it again until it prints `No problems found.`
- Make sure the test email arrived (check spam too).

### Step 9. Queue and scheduler (recommended)

If `QUEUE_CONNECTION` is not `sync`, a queue worker must be running (`php artisan queue:work`, usually under Supervisor), or codes will never arrive. If the project has no worker, either keep `QUEUE_CONNECTION=sync` or set `FREE_EMAIL_AUTH_QUEUE_MAIL=false`.

To delete old codes and expired trusted IPs daily, **add** one line to the scheduler. Do not remove existing schedules.

Laravel 11/12, `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('free-email-auth:prune')->daily();
```

Laravel 10, inside `schedule()` in `app/Console/Kernel.php`:

```php
$schedule->command('free-email-auth:prune')->daily();
```

### Step 10. Optional: customise the look and the text

```bash
php artisan vendor:publish --tag=free-email-auth-views   # code page and emails, to resources/views/vendor/free-email-auth
php artisan vendor:publish --tag=free-email-auth-lang    # all text, to lang/vendor/free-email-auth
php artisan vendor:publish --tag=free-email-auth-config  # config/free-email-auth.php
```

Only do this if the user asks for it.

### Step 11. Test it by hand

Follow [How to test](#how-to-test), then go through the [Final checklist](#final-checklist).

---

## Get your Brevo SMTP login and key

1. Create a free account at [brevo.com](https://www.brevo.com) and sign in.
2. Click your account name or **Settings** at the bottom left, then **SMTP & API**.
3. Open the **SMTP** tab. You will see:
   - **SMTP server:** `smtp-relay.brevo.com`
   - **Port:** `587` (or `2525`, or `465` with SSL)
   - **Login:** an address like `1a2b3c001@smtp-brevo.com`, which goes in `MAIL_USERNAME`.
4. Click **Generate a new SMTP key**, enter the verification code Brevo sends you, give the key a name (for example "my-site production"), keep the **Standard** variant, pick an expiry (or none), and click **Generate**.
5. Copy the key right away. Brevo shows it only once. It goes in `MAIL_PASSWORD`.

Use an **SMTP key**, not an API key. They are different. If the key leaks, delete it on the same page and generate a new one.

## Verify a sender in Brevo

Brevo only sends from addresses it trusts.

**Option A: a single sender address (quickest)**

1. Go to **Settings > Senders, Domains, IPs > Senders**.
2. Click **Add a sender**, enter a name and the address (for example `no-reply@your-domain.com`), and save.
3. Open the email Brevo sends to that address and click the verification link.

**Option B: authenticate the whole domain (best for deliverability)**

1. Go to **Settings > Senders, Domains, IPs > Domains** and click **Add a domain**.
2. Enter your domain. Either let Brevo connect to your DNS provider automatically, or choose **Authenticate the domain yourself**.
3. Add the DNS records Brevo shows: the **Brevo code** (TXT), **DKIM** (CNAME or TXT), and **DMARC** (TXT, one per domain).
4. Click **Authenticate this email domain**. DNS can take up to 48 hours.

Free email domains such as gmail.com or yahoo.com cannot be authenticated. Use an address on your own domain for `MAIL_FROM_ADDRESS`.

---

## Trusted proxies (get the real visitor IP)

The package uses Laravel's `$request->ip()`. Behind a proxy, Laravel only reads the real visitor IP from the `X-Forwarded-For` header if the proxy is trusted. **Add** to the existing configuration. Do not remove what is there.

**Never trust all proxies (`'*'`) if the web server can also be reached directly from the internet.** An attacker could then fake any IP with a header.

### Cloudflare

Trust only Cloudflare's IP ranges. Get the current list from <https://www.cloudflare.com/ips/>. It changes rarely, but check it.

Laravel 11/12, `bootstrap/app.php`. Add the `trustProxies` call inside the existing `withMiddleware` closure:

```php
->withMiddleware(function (Middleware $middleware) {
    // ...existing lines stay...
    $middleware->trustProxies(at: [
        // Cloudflare IPv4 and IPv6 ranges from https://www.cloudflare.com/ips/
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ]);
})
```

Laravel 10, `app/Http/Middleware/TrustProxies.php`. Set the `$proxies` property to the same array:

```php
protected $proxies = [
    '173.245.48.0/20', /* ...the rest of the ranges above... */
];
```

If the site is behind **Cloudflare and** a load balancer, trust both.

A package such as [monicahq/laravel-cloudflare](https://github.com/monicahq/laravel-cloudflare) can keep the Cloudflare list up to date for you. Use it only if the user agrees to another dependency.

### Load balancer or reverse proxy (AWS ELB/ALB, DigitalOcean, Nginx on another server, Docker/Traefik)

Trust the proxy's private IP or subnet:

```php
// Laravel 11/12, bootstrap/app.php
$middleware->trustProxies(at: ['10.0.0.0/8']); // replace with your load balancer's subnet

// Laravel 10, app/Http/Middleware/TrustProxies.php
protected $proxies = ['10.0.0.0/8'];
```

On AWS ELB, also trust the AWS headers:

```php
use Illuminate\Http\Request;

$middleware->trustProxies(at: ['10.0.0.0/8'], headers: Request::HEADER_X_FORWARDED_AWS_ELB);
```

Only if the app servers are **not** reachable from the internet except through the load balancer may you use `at: '*'`.

### Check it worked

Add a temporary route, open it from your phone on mobile data, and compare with "what is my IP". Then remove the route.

```php
Route::get('/ip-check', fn (\Illuminate\Http\Request $r) => $r->ip());
```

---

## How to test

Use a browser where you are logged out.

1. **New IP:** log in with a real account. You should land on `/login/verify` and get an email with a 6-digit code. You should **not** be logged in yet. Visiting the dashboard sends you back to the code page.
2. **Wrong code:** type a wrong code. You see "That code is not correct". After 5 wrong codes, you must request a new one.
3. **Correct code:** type the right code. You are logged in and land on the dashboard.
4. **Known IP:** log out and log in again. No code is asked for.
5. **Resend:** start a new login from another network (for example a phone on mobile data). The **Resend code** button is disabled for 60 seconds, then sends a new code. The old code stops working.
6. **Warning popup:** log out and type a wrong password 5 times for the same email. After the 5th try a popup says "You have made 5 failed login attempts. On attempt 6 you will be blocked by the system for 15 minutes. Please contact the developer." It works on phones, and closes with **OK**, Escape or a tap outside it.
7. **Limiter:** the 6th try says "Too many login attempts. Please try again in N minutes", even with the right password.
8. **Owner alert:** right after the 5th try, the `SECURITY_ALERT_EMAIL` inbox gets **one** "Login blocked" email with the email, IP, time, device and number of attempts, and no password. More failed tries during the block send no more alerts. If it arrives late, the queue worker is not running (see Step 9).

To reset during testing, wait 15 minutes, or run `php artisan cache:clear` (this clears the whole app cache) and delete rows from `free_email_auth_trusted_ips`.

### Automated tests (package development)

```bash
git clone https://github.com/dongjrperez-netizen/free-email-authentication
cd free-email-authentication
composer install
vendor/bin/phpunit
```

They cover known IP, new IP, wrong code, expired code, single-use codes, the limiter, only one owner alert per block, existing limiter detection and the compatibility check. CI runs them on Laravel 10, 11 and 12.

---

## Final checklist

Report each item to the user as done or not done:

- [ ] Compatibility check printed `RESULT: COMPATIBLE`
- [ ] Existing login code and limiter were inspected and not modified
- [ ] Package installed with Composer from GitHub
- [ ] `.env` has the Brevo SMTP settings, `MAIL_FROM_ADDRESS` (verified in Brevo) and `SECURITY_ALERT_EMAIL`
- [ ] `.env.example` has the new variable names with placeholders only, and no real key is committed
- [ ] `php artisan migrate` created the two `free_email_auth_*` tables
- [ ] Trusted proxies are set (or the user confirmed there is no proxy), and `/ip-check` showed the real IP
- [ ] `php artisan free-email-auth:doctor` printed `No problems found.` and the test email arrived
- [ ] Limiter mode is right: `existing` if the app had a limiter, `package` otherwise (shown by the doctor)
- [ ] The doctor's "Cache store for the limiter" line is OK (not `array`)
- [ ] Queue worker is running, or mail is sent synchronously
- [ ] Prune command scheduled daily
- [ ] Manual tests 1 to 8 above pass

---

## Configuration reference

All settings live in `config/free-email-auth.php` and can be set from `.env`:

| `.env` variable | Default | Meaning |
|---|---|---|
| `FREE_EMAIL_AUTH_ENABLED` | `true` | Master switch |
| `FREE_EMAIL_AUTH_GUARDS` | `web` | Comma-separated session guards to protect |
| `FREE_EMAIL_AUTH_TRUST_DAYS` | `30` | Days an IP stays trusted after a correct code |
| `FREE_EMAIL_AUTH_CODE_EXPIRES_MINUTES` | `10` | Code lifetime |
| `FREE_EMAIL_AUTH_CODE_MAX_ATTEMPTS` | `5` | Wrong codes before the code is burned |
| `FREE_EMAIL_AUTH_RESEND_COOLDOWN_SECONDS` | `60` | Wait between resends |
| `FREE_EMAIL_AUTH_RESEND_MAX` / `_WINDOW_MINUTES` | `5` / `15` | Resends allowed per window |
| `FREE_EMAIL_AUTH_TRUST_ON_REGISTRATION` | `true` | Trust the IP a new user registered from |
| `FREE_EMAIL_AUTH_HOME` | `/dashboard` | Where to go after a correct code, when there is no "intended" URL |
| `FREE_EMAIL_AUTH_LOGIN_ROUTE` | `login` | Route name of the login page |
| `FREE_EMAIL_AUTH_ROUTE_PREFIX` | `login/verify` | URL of the code page |
| `FREE_EMAIL_AUTH_LIMITER` | `auto` | `auto`, `existing`, `package` or `off` |
| `FREE_EMAIL_AUTH_MAX_ATTEMPTS` / `_LOCKOUT_MINUTES` | `5` / `15` | Failed tries per email + IP that send the alert and show the popup, and how long the next try is blocked |
| `FREE_EMAIL_AUTH_WARNING_POPUP` | `true` | Show the warning popup after the 5th failed try |
| `FREE_EMAIL_AUTH_DEVELOPER_CONTACT` | none | Added to the popup as "Contact: ..." |
| `FREE_EMAIL_AUTH_WARNING_INJECT` | `true` | Add the popup to pages automatically. Set `false` and put `@include('free-email-auth::attempt-warning')` before `</body>` in the login layout to place it yourself |
| `FREE_EMAIL_AUTH_IP_MAX_ATTEMPTS` / `_IP_LOCKOUT_MINUTES` | `20` / `15` | Wider limit per IP |
| `FREE_EMAIL_AUTH_USERNAME_FIELD` | `email` | Login form field with the email |
| `FREE_EMAIL_AUTH_ERROR_FIELD` | same as above | Field the "too many attempts" error is shown on |
| `SECURITY_ALERT_EMAIL` | none | Owner alert address. No alerts when empty. |
| `FREE_EMAIL_AUTH_ALERTS_PER_HOUR` | `10` | Hard cap on alert emails |
| `FREE_EMAIL_AUTH_QUEUE_MAIL` | `true` | Queue emails when the queue is not `sync` |

## How it works

- **Login event.** After a correct password, Laravel fires `Login`. If the user's IP is not trusted, the package quietly undoes the session login (without cycling the remember token, so other devices stay signed in), stores a pending login in the session, and emails a code. The login response is redirected to the code page. "Remember me" cookie logins from a new IP are stopped the same way.
- **Codes** are stored with `Hash::make`, expire after 10 minutes, are marked used in one atomic update, and are burned after 5 wrong tries. The pending login is tied to the IP it started from.
- **Limiter.** `Failed` counts failures whether or not the email exists, so the message never reveals which emails are registered. The 5th failure for an email + IP starts a block that lasts the full 15 minutes from that moment, fires `Lockout` (the owner alert) and flashes the warning popup. `Attempting` then refuses blocked logins with a validation error that shows the wait. A successful login clears the email + IP counter but not the per-IP counter.
- **Warning popup.** A small self-contained popup (no Tailwind or CSS file needed) is added before `</body>` of the page shown after the 5th failure, and closed to login pages so Livewire and Inertia forms can open it without a reload. Livewire gets a `free-email-auth-warning` browser event; Inertia gets the text in the validation errors as `free_email_auth_warning`. Inline styles and script use Laravel's Vite CSP nonce when one is set.
- **Alerts** listen to Laravel's `Lockout` event, which Breeze, Fortify and laravel/ui fire too. Duplicates are prevented with cache locks per email and per IP for the length of the block, plus an hourly cap.
- **Emails** are queued (with the payload encrypted) when a real queue is configured, otherwise sent straight away.

## Troubleshooting

| Problem | Fix |
|---|---|
| `composer require` fails with "affected by security advisories" | Composer 2.9+ refuses packages with known security problems, and every Laravel 10 and 11 release now has one because they no longer get security fixes. The real fix is to upgrade the site to Laravel 12. If that is not possible right now, **ask the user first**, then run the same `composer require` command once with `COMPOSER_NO_SECURITY_BLOCKING=1` in front of it (PowerShell: `$env:COMPOSER_NO_SECURITY_BLOCKING=1` on the line before). Do not change Composer's global settings. |
| Codes or alerts never arrive | Run `php artisan free-email-auth:doctor --send-test=you@example.com`. Check `storage/logs/laravel.log`. If `QUEUE_CONNECTION` is not `sync`, make sure `php artisan queue:work` is running. Check the spam folder. |
| `535 Authentication failed` | `MAIL_USERNAME` must be the Brevo SMTP **login** (`...@smtp-brevo.com`), not your account email, unless the SMTP page shows otherwise. `MAIL_PASSWORD` must be an **SMTP key**, not an API key. Generate a new key if unsure. |
| Brevo rejects the sender, or mail is not delivered | `MAIL_FROM_ADDRESS` must be a verified sender or on an authenticated domain. See [Verify a sender in Brevo](#verify-a-sender-in-brevo). |
| Connection timeout to `smtp-relay.brevo.com` | The host blocks port 587. Try `MAIL_PORT=2525`, or `MAIL_PORT=465` with `MAIL_ENCRYPTION=ssl` (Laravel 10) / `MAIL_SCHEME=smtps` (Laravel 11/12). |
| Every user is asked for a code every time, or everyone gets blocked together | The app sees the proxy IP, not the visitor's. Set [trusted proxies](#trusted-proxies-get-the-real-visitor-ip) and check with `/ip-check`. |
| The code page says the session expired | The code is older than 10 minutes, the visitor's IP changed (common when switching between Wi-Fi and mobile data), or the session driver is `array`. Log in again. |
| After login nothing happens / user sees the login page again | Check that the `web` middleware group is used on the login route and that sessions work. Run the doctor. Inertia logins are sent to the code page automatically. For JSON/axios logins the response is `403` with `verification_required: true` and `verify_url`: redirect the browser to `verify_url`. |
| Two different "too many attempts" messages | The app's own limiter and this package both use 5 tries, so the user sees one or the other on the 6th try. Both are fine. To keep only the app's wording, add its `auth.throttle` translation; this package uses it when present. |
| "Too many attempts" error not shown under the field | Set `FREE_EMAIL_AUTH_ERROR_FIELD` to the field your form displays errors for (Breeze Livewire: `form.email`). |
| Owner gets no alert | Is `SECURITY_ALERT_EMAIL` set? Run `php artisan config:clear`. Only one alert is sent per block period, and at most `FREE_EMAIL_AUTH_ALERTS_PER_HOUR` per hour. If `QUEUE_CONNECTION` is not `sync`, the alert waits in the queue until `php artisan queue:work` runs. |
| Limiter never blocks, or only sometimes | Run the doctor. 1) The cache store must not be `array` (set `CACHE_STORE=file`, `database` or `redis`; Laravel 10: `CACHE_DRIVER`). 2) The login must go through `Auth::attempt()` (or `Auth::validate()`): a login that checks the password with `Hash::check` and then calls `Auth::login()` never reports a failure, see [COMPATIBILITY.md](COMPATIBILITY.md). 3) If the form field is not `email`, set `FREE_EMAIL_AUTH_USERNAME_FIELD`. 4) Behind Cloudflare or a load balancer, set [trusted proxies](#trusted-proxies-get-the-real-visitor-ip). 5) Run `php artisan config:clear` after changing `.env`. |
| Warning popup does not appear | The login page must be a full HTML page with `</body>`, served through the `web` middleware group. If it still does not show (for example a page cached by a CDN), set `FREE_EMAIL_AUTH_WARNING_INJECT=false` and add `@include('free-email-auth::attempt-warning')` before `</body>` in the login layout. |
| Users without an email column | Set `FREE_EMAIL_AUTH_EMAIL_COLUMN`. Users with no email address are let in without a code, and a warning is logged. |
| Need to turn it off quickly | Set `FREE_EMAIL_AUTH_ENABLED=false` and run `php artisan config:clear`. |
| Uninstall | `composer remove dongjrperez/free-email-authentication`, remove the `.env` lines, and drop the two `free_email_auth_*` tables. |

## Security notes

- Real keys only go in `.env`, which must stay in `.gitignore`. Never commit it.
- Codes are hashed, expire, are single use and are attempt limited. Resends are rate limited.
- The attempted password is never read, stored, logged or emailed by this package.
- Error messages are the same whether or not an email is registered.

## License

MIT. See [LICENSE](LICENSE).
