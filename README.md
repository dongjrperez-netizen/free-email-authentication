# free-email-authentication

Login protection for an existing Laravel 10, 11 or 12 app, using any SMTP provider (built and documented for Brevo).

> **Work in progress.** The full, step-by-step install guide (written so an AI coding assistant can follow it) arrives in a later release. This page only covers what is built so far.

## What it does

- **Email code for new IP addresses.** After a correct email and password, if this user has never verified the visitor's IP address, the login is paused and a 6-digit code is emailed. The user is only signed in once the code is right. The IP is then trusted for 30 days (configurable).
- Works with any login system built on Laravel's session guard (Breeze, Jetstream / Fortify, laravel/ui, Livewire, Inertia or a custom controller), because it hooks into Laravel's `Login` event instead of replacing your login code.
- Codes are stored hashed, expire after 10 minutes, and can be used once. Wrong codes and resends are limited.
- "Remember me" logins from a new IP are challenged too.
- Emails go through your queue when you have one.

Coming next: a login limiter (that connects to your existing one when you have it) and an alert email to the site owner.

## Quick install (developers)

```bash
composer config repositories.free-email-authentication vcs https://github.com/dongjrperez-netizen/free-email-authentication
composer require dongjrperez/free-email-authentication:dev-main
php artisan migrate
```

Copy the variables you need from `.env.example` into your `.env`.

## Tests

```bash
composer install
vendor/bin/phpunit
```

## License

MIT. See [LICENSE](LICENSE).
