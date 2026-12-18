<?php

namespace App\Http\Requests\WorkOrders;

use App\Support\BusinessClock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Diagnosis for the client and the estimated delivery date (today or later,
 * in the business time zone). Both are mandatory.
 */
class SaveDiagnosisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('diagnose', $this->route('workOrder'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('diagnosis'))) {
            $this->merge(['diagnosis' => trim($this->input('diagnosis'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'diagnosis' => ['required', 'string', 'max:5000', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'],
            'estimated_delivery_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.BusinessClock::today()->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'estimated_delivery_on.after_or_equal' => __('work_orders.validation.date_past'),
            'estimated_delivery_on.date_format' => __('work_orders.validation.date_format'),
            'diagnosis.not_regex' => __('work_orders.validation.no_control'),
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
