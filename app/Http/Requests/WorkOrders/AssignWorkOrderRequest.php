<?php

namespace App\Http\Requests\WorkOrders;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Assign or reassign the technician (null = unassign): only assignable technicians.
 */
class AssignWorkOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('assign', $this->route('workOrder'));
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('technician_id') === '') {
            $this->merge(['technician_id' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'technician_id' => [
                'present', 'nullable', 'integer',
                Rule::exists('users', 'id')->where(fn ($q) => $q
                    ->whereNotNull('password')->whereNull('deactivated_at')->where('is_technician', true)),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['technician_id.exists' => __('work_orders.validation.technician_not_assignable')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('work_orders.attributes');
    }

    public function technicianId(): ?int
    {
        $id = $this->validated('technician_id');

        return $id === null ? null : (int) $id;
    }
}
