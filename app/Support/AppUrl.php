<?php

namespace App\Support;

/**
 * Absolute URLs built from APP_URL instead of the current request.
 *
 * Links sent by mail (invitations, password resets) must never depend on the
 * request's Host header: when the notification is built during a request
 * (sync queue, a misconfigured server) a forged Host would turn the link into
 * one pointing to an attacker's site, leaking the token.
 */
final class AppUrl
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function route(string $name, array $parameters = []): string
    {
        return rtrim((string) config('app.url'), '/').route($name, $parameters, false);
    }

    /**
     * Trusted Host header patterns: only the exact host of APP_URL (no
     * subdomains). Empty when APP_URL has no host (nothing is restricted).
     *
     * @return list<string>
     */
    public static function trustedHostPatterns(): array
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? ['^'.preg_quote($host).'$'] : [];
    }
}
