<?php

namespace App\Http\Requests\Security;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    use ValidatesGrantableRoles;

    /**
     * users.create; sending "roles" additionally requires roles.assign.
     */
    public function authorize(): bool
    {
        $actor = $this->user();

        if (! $actor->can('create', User::class)) {
            return false;
        }

        return ! $this->has('roles') || $actor->can('assignRoles', User::class);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeEmail();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'is_technician' => ['sometimes', 'boolean'],
            ...$this->roleRules(),
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [$this->grantableRolesValidator()];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => __('users.validation.email_taken'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('users.attributes');
    }
}
