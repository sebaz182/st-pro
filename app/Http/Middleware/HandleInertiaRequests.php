<?php

namespace App\Http\Middleware;

use App\Enums\PermissionName;
use App\Models\BusinessProfile;
use App\Models\User;
use App\Support\BrandTheme;
use App\Support\Modules;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * Only the minimum user data is shared. Permissions are sent to show or
     * hide UI elements; the server always authorizes again through Policies.
     * Values are closures so they are resolved at render time (after
     * EnsureUserIsActive may have logged the user out).
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            // Name of the business (the product name APP_NAME is never shown to the client).
            'name' => fn () => BusinessProfile::current()->name,
            // Public brand data (it also reaches guests on the login page):
            // never the address, tax data or audit columns.
            'brand' => fn () => BrandTheme::props(),
            // Keys of the modules that are on (hide menu items of the others).
            'modules' => fn () => Modules::activeKeys(),
            // Effective theme of the user: light, dark, system or brand.
            'theme' => fn () => BrandTheme::effectiveTheme($request->user(), $request->cookie('theme')),
            'app' => fn () => [
                'version' => config('app.version'),
            ],
            'auth' => fn () => $this->authProps($request->user()),
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
            ],
        ];
    }

    /**
     * @return array{user: array{id: int, name: string, email: string}|null, permissions: list<string>}
     */
    private function authProps(?User $user): array
    {
        if ($user === null) {
            return ['user' => null, 'permissions' => []];
        }

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'permissions' => $user->permissionNames()
                ->intersect(array_column(PermissionName::visible(), 'value'))
                ->sort()->values()->all(),
        ];
    }
}
