<?php

namespace App\Services;

/**
 * Validates user supplied redirect targets so the auth flows can never bounce a
 * user to an external site (open redirect / phishing vector).
 *
 * A redirect is only considered safe when it is:
 *  - a relative path that starts with exactly one slash ("/client/babyrental"), or
 *  - an absolute http(s) URL whose host belongs to this platform
 *    (the APP_URL host, one of its subdomains, or a host listed in
 *    config('app.allowed_redirect_hosts')).
 *
 * Everything else falls back to the caller provided default.
 */
class SafeRedirectService
{
    public static function url(?string $candidate, string $fallback = '/'): string
    {
        $url = trim((string) $candidate);

        // Empty value, whitespace, control chars or backslashes are never valid
        // (control chars would allow header injection, backslash is a known
        // browser parsing trick: "https://evil.com\@good.com").
        if ($url === '' || preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            return $fallback;
        }

        // Protocol-relative ("//evil.com") and backslash variants.
        if (str_starts_with($url, '//') || str_starts_with($url, '/\\')) {
            return $fallback;
        }

        // Internal path: /client/babyrental, /my-orders, /#mitra-rental, ...
        if (str_starts_with($url, '/')) {
            return $url;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || empty($parts['host'])) {
            return $fallback;
        }

        $scheme = strtolower($parts['scheme'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true)) {
            return $fallback;
        }

        // "https://rentalbase.id@evil.com" style userinfo tricks.
        if (isset($parts['user']) || isset($parts['pass'])) {
            return $fallback;
        }

        $host = strtolower($parts['host']);

        foreach (self::allowedHosts() as $allowedHost) {
            if ($host === $allowedHost || str_ends_with($host, '.'.$allowedHost)) {
                return $url;
            }
        }

        return $fallback;
    }

    public static function isSafe(?string $candidate): bool
    {
        return self::url($candidate, '') !== '';
    }

    /**
     * @return array<int, string>
     */
    protected static function allowedHosts(): array
    {
        $hosts = [];

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (is_string($appHost) && $appHost !== '') {
            $hosts[] = strtolower($appHost);
        }

        foreach ((array) config('app.allowed_redirect_hosts', []) as $extraHost) {
            if (is_string($extraHost) && $extraHost !== '') {
                $hosts[] = strtolower(trim($extraHost));
            }
        }

        // Local development & test suite hit the app through localhost.
        if (app()->environment(['local', 'testing'])) {
            $hosts[] = 'localhost';
            $hosts[] = '127.0.0.1';
        }

        return array_values(array_unique($hosts));
    }
}
