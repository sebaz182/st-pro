<?php

namespace App\Http\Controllers\Security;

use App\Actions\Security\DeleteUser;
use App\Actions\Security\InviteUser;
use App\Actions\Security\UpdateUser;
use App\Enums\UserStatus;
use App\Enums\UserUpdateOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\Security\StoreUserRequest;
use App\Http\Requests\Security\UpdateUserRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    /**
     * Sortable columns (whitelist) => default direction.
     */
    private const SORTS = [
        'name' => 'asc',
        'email' => 'asc',
        'last_login_at' => 'desc',
        'created_at' => 'desc',
    ];

    private const PER_PAGE = 15;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $filters = $this->filters($request);
        $actor = $request->user();

        $users = User::query()
            ->with(['roles:id,name', 'roles.permissions:id,name', 'permissions:id,name'])
            ->search($filters['search'])
            ->when($filters['status'], fn ($query, string $status) => $query->status(UserStatus::from($status)))
            ->when($filters['role'], fn ($query, int $role) => $query->whereHas('roles', fn ($q) => $q->whereKey($role)))
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status()->value,
                'status_label' => $user->status()->label(),
                'roles' => $user->roles->map(fn (Role $role) => ['id' => $role->id, 'name' => $role->name])->values(),
                'is_technician' => $user->is_technician,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
                'is_self' => $actor->is($user),
                // Never accepted the invitation (no password yet). Activating
                // such a user sends a new invitation.
                'awaiting_invitation' => $user->password === null,
                // Whether the user has permissions the actor lacks (rule 8);
                // which ones is not exposed.
                'has_more_permissions' => ! $actor->hasAllPermissionsOf($user),
                'can' => $this->userAbilities($actor, $user),
            ]);

        return Inertia::render('users/Index', [
            'users' => $users,
            'filters' => $filters,
            'statuses' => UserStatus::options(),
            'roles' => Role::query()->orderBy('name')->get(['id', 'name']),
            'sorts' => array_keys(self::SORTS),
            'can' => [
                'create' => $actor->can('create', User::class),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', User::class);

        $actor = $request->user();
        $canAssign = $actor->can('assignRoles', User::class);

        return Inertia::render('users/Create', [
            'roles' => $canAssign ? $this->assignableRoles($actor) : [],
            'can' => [
                'assign_roles' => $canAssign,
            ],
        ]);
    }

    public function store(StoreUserRequest $request, InviteUser $inviteUser): RedirectResponse
    {
        $user = $inviteUser->handle(
            $request->user(),
            $request->safe()->only(['name', 'email', 'is_technician']),
            $request->roleIds()?->all() ?? [],
        );

        return to_route('users.index')->with('success', __('users.flash.created', ['email' => $user->email]));
    }

    public function edit(Request $request, User $user): Response
    {
        $this->authorize('update', $user);

        $actor = $request->user();
        $canAssign = $actor->can('assignRoles', User::class);
        $user->load(['roles:id,name', 'creator:id,name', 'updater:id,name']);

        return Inertia::render('users/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_technician' => $user->is_technician,
                'status' => $user->status()->value,
                'status_label' => $user->status()->label(),
                'role_ids' => $user->roles->pluck('id')->values(),
                'roles' => $user->roles->map(fn (Role $role) => ['id' => $role->id, 'name' => $role->name])->values(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'deactivated_at' => $user->deactivated_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
                'updated_at' => $user->updated_at?->toIso8601String(),
                'created_by' => $user->creator?->name,
                'updated_by' => $user->updater?->name,
                'is_self' => $actor->is($user),
                'awaiting_invitation' => $user->password === null,
            ],
            'roles' => $canAssign ? $this->assignableRoles($actor) : [],
            'can' => [
                'assign_roles' => $canAssign && ! $actor->is($user),
                // Nobody changes their own email (rule 13).
                'change_email' => ! $actor->is($user) && $actor->can('changeEmail', $user),
                ...$this->userAbilities($actor, $user),
            ],
        ]);
    }

    public function update(UpdateUserRequest $request, User $user, UpdateUser $updateUser): RedirectResponse
    {
        $outcome = $updateUser->handle(
            $request->user(),
            $user,
            $request->safe()->only(['name', 'email', 'is_technician']),
            $request->roleIds()?->all(),
        );

        $message = match ($outcome) {
            UserUpdateOutcome::InvitationSent => __('users.flash.updated_invitation_sent', ['email' => $user->email]),
            UserUpdateOutcome::EmailChanged => __('users.flash.updated_email_changed'),
            UserUpdateOutcome::Updated => __('users.flash.updated'),
        };

        return to_route('users.index')->with('success', $message);
    }

    /**
     * Hard delete: only users with a pending invitation (rule 9, enforced by the Policy).
     */
    public function destroy(User $user, DeleteUser $deleteUser): RedirectResponse
    {
        $this->authorize('delete', $user);

        $deleteUser->handle($user);

        return to_route('users.index')->with('success', __('users.flash.deleted'));
    }

    /**
     * Roles the actor may assign, with a flag telling which ones can be granted.
     *
     * @return Collection<int, array{id: int, name: string, is_system: bool, grantable: bool}>
     */
    private function assignableRoles(User $actor): Collection
    {
        return Role::query()
            ->with('permissions:id,name')
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'is_system' => $role->is_system,
                'grantable' => $actor->canGrantRole($role),
            ]);
    }

    /**
     * @return array<string, bool>
     */
    private function userAbilities(User $actor, User $user): array
    {
        return [
            'update' => $actor->can('update', $user),
            'deactivate' => $actor->can('deactivate', $user),
            'activate' => $actor->can('activate', $user),
            'resend_invitation' => $actor->can('resendInvitation', $user),
            'send_password_reset' => $actor->can('sendPasswordReset', $user),
            'delete' => $actor->can('delete', $user),
        ];
    }

    /**
     * Query string filters, sanitized against whitelists (invalid values are ignored).
     *
     * @return array{search: string, status: string|null, role: int|null, sort: string, direction: string}
     */
    private function filters(Request $request): array
    {
        $status = $request->query('status');
        $sort = $request->query('sort');
        $direction = $request->query('direction');
        $role = filter_var($request->query('role'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        $sort = is_string($sort) && array_key_exists($sort, self::SORTS) ? $sort : 'name';

        return [
            'search' => is_string($request->query('search')) ? mb_substr(trim($request->query('search')), 0, 100) : '',
            'status' => is_string($status) && in_array($status, UserStatus::values(), true) ? $status : null,
            'role' => $role === false ? null : $role,
            'sort' => $sort,
            'direction' => in_array($direction, ['asc', 'desc'], true) ? $direction : self::SORTS[$sort],
        ];
    }
}
