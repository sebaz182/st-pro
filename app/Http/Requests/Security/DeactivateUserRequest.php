<?php

namespace App\Http\Requests\Security;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Authorization for deactivating a user (users.deactivate, not oneself,
 * subset rule). The "last active administrator" rule needs a row lock, so it
 * is checked by the DeactivateUser action inside the transaction.
 */
class DeactivateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('deactivate', $this->target());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }

    public function target(): User
    {
        return $this->route('user');
    }
}
