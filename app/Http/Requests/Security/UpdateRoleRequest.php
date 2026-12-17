<?php

namespace App\Http\Requests\Security;

use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
{
    use ValidatesGrantablePermissions;

    /**
     * roles.update; system roles cannot be modified.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->target());
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeName();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique(Role::class, 'name')->where('guard_name', 'web')->ignore($this->target()->getKey()),
            ],
            ...$this->permissionRules(),
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            $this->grantablePermissionsValidator($this->target()->permissions()->pluck('name')->all()),
        ];
    }

    public function target(): Role
    {
        return $this->route('role');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => __('roles.validation.name_taken'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('roles.attributes');
    }
}
