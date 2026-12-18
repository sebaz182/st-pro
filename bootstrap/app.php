<?php

use App\Exceptions\StaleWorkOrderException;
use App\Http\Controllers\WorkOrders\PublicStatusController;
use App\Http\Middleware\EnsureModuleIsEnabled;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\TrustProxies;
use App\Support\AppUrl;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\TrustProxies as FrameworkTrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Env;
use Symfony\Component\HttpKernel\Exception\HttpException;

// .env values are read into $_ENV/$_SERVER only, never putenv(): the process
// environment is shared between threads in a thread-safe PHP (Apache mod_php on
// Windows), and concurrent requests could read a half-loaded environment
// (intermittent 400 "invalid host" / fallback to the default database).
Env::disablePutenv();

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Reject requests whose Host header is not the host of APP_URL (no
        // subdomains). Laravel's TrustHosts skips the check in the "local"
        // environment and when running the tests, so it only acts in
        // production (and any other non-local environment).
        $middleware->trustHosts(at: fn () => AppUrl::trustedHostPatterns(), subdomains: false);

        // Only the proxies of TRUSTED_PROXIES are trusted (empty = none).
        $middleware->replace(FrameworkTrustProxies::class, TrustProxies::class);

        // `module:agenda`: 404 while the module is switched off (docs 1.6).
        $middleware->alias(['module' => EnsureModuleIsEnabled::class]);

        // The "theme" cookie is read by JavaScript (no flash on first paint),
        // so it is neither encrypted nor httpOnly. It only holds light, dark,
        // system or brand.
        $middleware->encryptCookies(except: ['theme']);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            // After Inertia's middleware so its redirect gets the 303 conversion;
            // shared props are lazy, so they reflect the logout.
            EnsureUserIsActive::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Never flash passwords to the session ("old input") when a
        // validation fails. Inertia forms keep their own state, so nothing
        // reads them back. The device password of a work order is a secret
        // too: the session payload is stored unencrypted in the database.
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'device_password']);

        // Expired CSRF token on the public quote form: a page of its own that invites to reload.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() === 419 && $request->routeIs('public-quote.*')) {
                return PublicStatusController::respond('public.expired', ['token' => (string) $request->route('token')], 419);
            }
        });

        // The work order changed under the user's feet: 409 for JSON, back with a message otherwise.
        $exceptions->render(function (StaleWorkOrderException $e, Request $request) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return back()->with('error', $e->getMessage());
        });
    })->create();
