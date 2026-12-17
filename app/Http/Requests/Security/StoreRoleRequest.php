<?php

namespace App\Http\Requests\Security;

use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoleRequest extends FormRequest
{
    use ValidatesGrantablePermissions;

    public function authorize(): bool
    {
        return $this->user()->can('create', Role::class);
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
            'name' => ['required', 'string', 'max:100', Rule::unique(Role::class, 'name')->where('guard_name', 'web')],
            ...$this->permissionRules(),
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [$this->grantablePermissionsValidator([])];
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
