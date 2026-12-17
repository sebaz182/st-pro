<?php

namespace App\Http\Requests\Security;

use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DestroyRoleRequest extends FormRequest
{
    /**
     * roles.delete; system roles cannot be deleted.
     */
    public function authorize(): bool
    {
        return $this->user()->can('delete', $this->target());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * A role can only be deleted when no user has it (rule 7).
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->target()->users()->exists()) {
                    $validator->errors()->add('role', __('roles.validation.has_users'));
                }
            },
        ];
    }

    public function target(): Role
    {
        return $this->route('role');
    }
}
