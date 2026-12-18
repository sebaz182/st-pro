<?php

namespace App\Http\Requests\WorkOrders;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Reason of a pause (waiting for parts): mandatory.
 */
class PauseWorkOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('diagnose', $this->route('workOrder'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $value = trim($this->input('reason'));
            $this->merge(['reason' => $value === '' ? null : $value]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => __('work_orders.validation.reason_required'),
            'reason.not_regex' => __('work_orders.validation.no_control'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('work_orders.attributes');
    }
}
