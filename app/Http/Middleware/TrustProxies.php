<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Trusts only the proxies listed in TRUSTED_PROXIES (config('ops.trusted_proxies');
 * empty = none), so that request()->ip() and the rate limits by IP see the
 * real visitor behind a proxy.
 */
class TrustProxies extends Middleware
{
    protected function proxies()
    {
        $proxies = (array) config('ops.trusted_proxies', []);

        return $proxies === [] ? null : $proxies;
    }
}
