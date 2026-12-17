<?php

namespace App\Http\Requests\Security;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    use ValidatesGrantableRoles;

    /**
     * users.update over a user whose permissions are a subset of the actor's;
     * sending "roles" additionally requires roles.assign, and changing another
     * user's email requires users.change_email (rule 13). Changing the own
     * email is a validation error (see after()).
     */
    public function authorize(): bool
    {
        $actor = $this->user();
        $target = $this->target();

        if (! $actor->can('update', $target)) {
            return false;
        }

        if ($this->emailChanged() && ! $actor->is($target) && ! $actor->can('changeEmail', $target)) {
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
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class, 'email')->ignore($this->target()->getKey()),
            ],
            'is_technician' => ['sometimes', 'boolean'],
            ...$this->roleRules(),
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                // Nobody can change their own email, not even an admin (rule 13).
                if (! $validator->errors()->has('email') && $this->user()->is($this->target()) && $this->emailChanged()) {
                    $validator->errors()->add('email', __('users.validation.cannot_change_own_email'));
                }
            },
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || ! $this->has('roles')) {
                    return;
                }

                // Nobody can change their own roles (rule 4).
                if ($this->user()->is($this->target()) && $this->rolesChanged()) {
                    $validator->errors()->add('roles', __('users.validation.cannot_change_own_roles'));
                }
            },
            $this->grantableRolesValidator(),
        ];
    }

    public function target(): User
    {
        return $this->route('user');
    }

    /**
     * Whether the submitted email (normalized) differs from the current one.
     */
    public function emailChanged(): bool
    {
        $email = $this->input('email');

        return is_string($email) && Str::lower(trim($email)) !== Str::lower((string) $this->target()->email);
    }

    /**
     * Whether the submitted roles differ from the user's current roles.
     */
    public function rolesChanged(): bool
    {
        $submitted = collect((array) $this->input('roles', []))->map(fn ($id) => (int) $id)->unique()->sort()->values();
        $current = $this->target()->roles()->pluck('id')->sort()->values();

        return $submitted->all() !== $current->all();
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
