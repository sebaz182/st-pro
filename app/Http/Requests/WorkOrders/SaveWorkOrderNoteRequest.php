<?php

namespace App\Http\Requests\WorkOrders;

use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create (route without note: work_orders.update) and edit (own note, or any
 * with work_orders.notes_all) of an internal note.
 */
class SaveWorkOrderNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $note = $this->route('note');

        return $note instanceof WorkOrderNote
            ? $this->user()->can('update', $note)
            : $this->user()->can('update', $this->route('workOrder') ?? WorkOrder::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['body.not_regex' => __('work_orders.validation.no_control')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('work_orders.attributes');
    }
}
