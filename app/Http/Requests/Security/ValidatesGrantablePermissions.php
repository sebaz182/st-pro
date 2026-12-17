<?php

namespace App\Http\Requests\Security;

use App\Enums\PermissionName;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Shared rules for the "permissions" field of the role forms: names from the
 * PermissionName list that the actor holds (anti-escalation, rule 8).
 */
trait ValidatesGrantablePermissions
{
    protected function normalizeName(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, array<mixed>>
     */
    protected function permissionRules(): array
    {
        return [
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(array_column(PermissionName::visible(), 'value'))],
        ];
    }

    /**
     * Validated permission names.
     *
     * @return list<string>
     */
    public function permissionNames(): array
    {
        return array_values(array_unique($this->validated('permissions', [])));
    }

    /**
     * Only permissions being added must be held by the actor; permissions the
     * role already had may be kept.
     *
     * @param  list<string>  $current
     */
    protected function grantablePermissionsValidator(array $current): \Closure
    {
        return function (Validator $validator) use ($current) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $mine = $this->user()->permissionNames();
            $added = array_diff((array) $this->input('permissions', []), $current);

            foreach ($added as $name) {
                if (! $mine->contains($name)) {
                    $validator->errors()->add('permissions', __('roles.validation.permission_not_grantable', [
                        'permission' => PermissionName::from($name)->label(),
                    ]));
                }
            }
        };
    }
}
