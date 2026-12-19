<?php

namespace Dong\FreeEmailAuth\Support;

use Illuminate\Support\Str;

/**
 * A small, dependency-free user agent summary such as "Chrome on Windows".
 * It is only used to help people recognise a login in an email.
 */
class UserAgent
{
    public static function describe(?string $userAgent): string
    {
        $userAgent = (string) $userAgent;

        if ($userAgent === '') {
            return 'Unknown device';
        }

        return static::browser($userAgent).' on '.static::platform($userAgent);
    }

    public static function browser(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Edg/') || str_contains($ua, 'Edge/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            Str::contains(strtolower($ua), ['curl', 'wget', 'python', 'postman', 'httpclient', 'bot']) => 'Script or bot',
            default => 'Unknown browser',
        };
    }

    public static function platform(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'unknown device',
        };
    }
}
