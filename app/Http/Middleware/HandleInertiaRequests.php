<?php

namespace App\Http\Middleware;

use App\Models\User;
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
            'name' => config('app.name'),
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
            'permissions' => $user->permissionNames()->sort()->values()->all(),
        ];
    }
}
