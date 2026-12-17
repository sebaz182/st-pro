<?php

namespace App\Http\Controllers\Security;

use App\Actions\Security\DeleteRole;
use App\Actions\Security\SaveRole;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Security\DestroyRoleRequest;
use App\Http\Requests\Security\StoreRoleRequest;
use App\Http\Requests\Security\UpdateRoleRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Role::class);

        $actor = $request->user();
        $search = is_string($request->query('search')) ? mb_substr(trim($request->query('search')), 0, 100) : '';

        $roles = Role::query()
            ->where('guard_name', 'web')
            ->with('permissions:id,name')
            ->withCount('users')
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($search, '\\%_').'%'))
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'is_system' => $role->is_system,
                'users_count' => $role->users_count,
                'permissions' => $this->visiblePermissionNames($role->permissions->pluck('name')),
                'can' => [
                    'update' => $actor->can('update', $role),
                    'delete' => $actor->can('delete', $role) && $role->users_count === 0,
                ],
            ]);

        return Inertia::render('roles/Index', [
            'roles' => $roles,
            'filters' => ['search' => $search],
            'permissions' => $this->permissionGroups($actor),
            'can' => [
                'create' => $actor->can('create', Role::class),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Role::class);

        return Inertia::render('roles/Create', [
            'permissions' => $this->permissionGroups($request->user()),
        ]);
    }

    public function store(StoreRoleRequest $request, SaveRole $saveRole): RedirectResponse
    {
        $saveRole->handle($request->user(), null, $request->validated('name'), $request->permissionNames());

        return to_route('roles.index')->with('success', __('roles.flash.created'));
    }

    public function edit(Request $request, Role $role): Response
    {
        $this->authorize('update', $role);

        $role->loadCount('users');

        return Inertia::render('roles/Edit', [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'is_system' => $role->is_system,
                'users_count' => $role->users_count,
                'permissions' => $this->visiblePermissionNames($role->permissions()->pluck('name')),
            ],
            'permissions' => $this->permissionGroups($request->user()),
            'can' => [
                'delete' => $request->user()->can('delete', $role) && $role->users_count === 0,
            ],
        ]);
    }

    public function update(UpdateRoleRequest $request, Role $role, SaveRole $saveRole): RedirectResponse
    {
        $saveRole->handle($request->user(), $role, $request->validated('name'), $request->permissionNames());

        return to_route('roles.index')->with('success', __('roles.flash.updated'));
    }

    public function destroy(DestroyRoleRequest $request, Role $role, DeleteRole $deleteRole): RedirectResponse
    {
        $deleteRole->handle($role);

        return to_route('roles.index')->with('success', __('roles.flash.deleted'));
    }

    /**
     * Permission names of the role, without the ones of a module that is off
     * (they are kept in the role, only hidden: docs/proyecto.md 1.6).
     *
     * @param  Collection<int, string>  $names
     * @return Collection<int, string>
     */
    private function visiblePermissionNames(Collection $names): Collection
    {
        $visible = array_map(fn (PermissionName $permission) => $permission->value, PermissionName::visible());

        return $names->filter(fn (string $name) => in_array($name, $visible, true))->sort()->values();
    }

    /**
     * Permissions grouped by resource, flagging the permissions the
     * actor may grant (anti-escalation).
     *
     * @return list<array{group: string, label: string, permissions: list<array{name: string, label: string, grantable: bool}>}>
     */
    private function permissionGroups(User $actor): array
    {
        $mine = $actor->permissionNames();

        return collect(PermissionName::visible())
            ->groupBy(fn (PermissionName $permission) => strtok($permission->value, '.'))
            ->map(fn ($permissions, string $group) => [
                'group' => $group,
                'label' => __("roles.groups.{$group}"),
                'permissions' => $permissions->map(fn (PermissionName $permission) => [
                    'name' => $permission->value,
                    'label' => $permission->label(),
                    'grantable' => $mine->contains($permission->value),
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }
}
