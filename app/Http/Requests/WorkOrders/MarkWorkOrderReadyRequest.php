<?php

namespace App\Http\Requests\WorkOrders;

use App\Enums\WorkOrderOutcome;
use App\Enums\WorkOrderStatus;
use App\Models\WorkOrder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Outcome valid for the current state: from diagnosis, not_repairable or
 * no_fault_found; from repair or waiting for parts, repaired or not_repairable
 * (with work_performed: the work done or the reason). The action checks again under lock.
 */
class MarkWorkOrderReadyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('diagnose', $this->route('workOrder'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('work_performed'))) {
            $value = trim($this->input('work_performed'));
            $this->merge(['work_performed' => $value === '' ? null : $value]);
        }
    }

    /**
     * @return list<string>
     */
    private function allowedOutcomes(): array
    {
        $order = $this->route('workOrder');

        return match ($order instanceof WorkOrder ? $order->status : null) {
            WorkOrderStatus::InDiagnosis => [WorkOrderOutcome::NotRepairable->value, WorkOrderOutcome::NoFaultFound->value],
            WorkOrderStatus::InRepair, WorkOrderStatus::WaitingParts => [WorkOrderOutcome::Repaired->value, WorkOrderOutcome::NotRepairable->value],
            default => [],
        };
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $order = $this->route('workOrder');
        $fromRepair = $order instanceof WorkOrder && in_array($order->status, [WorkOrderStatus::InRepair, WorkOrderStatus::WaitingParts], true);

        return [
            'outcome' => ['required', 'string', Rule::in($this->allowedOutcomes())],
            'work_performed' => [
                Rule::requiredIf($fromRepair && blank($order->work_performed)),
                'nullable', 'string', 'max:5000', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'outcome.in' => __('work_orders.validation.outcome_invalid'),
            'work_performed.required' => __('work_orders.validation.work_performed_required'),
            'work_performed.not_regex' => __('work_orders.validation.no_control'),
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
