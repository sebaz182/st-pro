<?php

namespace App\Http\Requests\Security;

use App\Models\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Shared rules for the "roles" field of the user forms: existing roles of the
 * web guard whose permissions are a subset of the actor's (anti-escalation).
 */
trait ValidatesGrantableRoles
{
    protected function normalizeEmail(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, array<mixed>>
     */
    protected function roleRules(): array
    {
        return [
            'roles' => ['sometimes', 'array'],
            'roles.*' => [
                'integer',
                'distinct',
                Rule::exists(Role::class, 'id')->where('guard_name', 'web'),
            ],
        ];
    }

    /**
     * Roles sent in the request (ids), or null when the field was not sent.
     *
     * @return Collection<int, int>|null
     */
    public function roleIds(): ?Collection
    {
        if (! $this->has('roles')) {
            return null;
        }

        return collect($this->validated('roles', []))->map(fn ($id) => (int) $id)->unique()->values();
    }

    protected function grantableRolesValidator(): \Closure
    {
        return function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || ! $this->has('roles')) {
                return;
            }

            $actor = $this->user();

            $roles = Role::query()
                ->with('permissions:id,name')
                ->whereIn('id', (array) $this->input('roles', []))
                ->get();

            foreach ($roles as $role) {
                if (! $actor->canGrantRole($role)) {
                    $validator->errors()->add('roles', __('users.validation.role_not_grantable', ['role' => $role->name]));
                }
            }
        };
    }
}
