<?php

namespace App\Http\Requests\WorkOrders;

use App\Support\BusinessClock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateEstimatedDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('diagnose', $this->route('workOrder'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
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
