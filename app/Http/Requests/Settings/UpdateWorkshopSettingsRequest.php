<?php

namespace App\Http\Requests\Settings;

use App\Enums\VatMode;
use App\Support\WorkshopSettings;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Configuración > Taller (D2): numbering, diagnosis fee, mandatory checklist,
 * label size, pickup code and texts.
 */
class UpdateWorkshopSettingsRequest extends FormRequest
{
    private const NO_CONTROL = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

    public function authorize(): bool
    {
        return $this->user()->can('update', WorkshopSettings::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_numeric($this->input('vat_rate'))) {
            $this->merge(['vat_rate' => (string) (float) $this->input('vat_rate')]);
        } elseif ($this->input('vat_rate') === '') {
            $this->merge(['vat_rate' => null]);
        }

        foreach (['work_order_prefix', 'quote_prefix', 'intake_terms', 'pickup_info', 'prices_text'] as $key) {
            if (is_string($this->input($key))) {
                $value = trim($this->input($key));
                $this->merge([$key => $value === '' && ! in_array($key, ['work_order_prefix', 'quote_prefix'], true) ? null : $value]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'work_order_prefix' => ['required', 'string', 'max:10', 'regex:/\A[A-Za-z0-9-]+\z/'],
            'work_order_start' => ['required', 'integer', 'min:1', 'max:99999999'],
            'diagnosis_fee' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'intake_checklist_required' => ['required', 'boolean'],
            'label_width_mm' => ['required', 'integer', 'min:30', 'max:120'],
            'label_height_mm' => ['required', 'integer', 'min:15', 'max:120'],
            'pickup_code_enabled' => ['required', 'boolean'],
            'intake_terms' => ['nullable', 'string', 'max:2000', 'not_regex:'.self::NO_CONTROL],
            'pickup_info' => ['nullable', 'string', 'max:1000', 'not_regex:'.self::NO_CONTROL],
            // Quotes: sent together by the form, but each one is optional so partial updates keep working.
            'quote_prefix' => ['sometimes', 'required', 'string', 'max:10', 'regex:/\A[A-Za-z0-9-]+\z/'],
            'diagnosis_fee_deductible' => ['sometimes', 'required', 'boolean'],
            'quote_validity_days' => ['sometimes', 'required', 'integer', 'min:1', 'max:90'],
            'vat_mode' => ['sometimes', 'required', Rule::enum(VatMode::class)],
            'vat_rate' => ['nullable', 'required_if:vat_mode,itemized', 'numeric', Rule::in(['10.5', '21', '27'])],
            'prices_text' => ['nullable', 'string', 'max:200', 'not_regex:'.self::NO_CONTROL],
            'public_quote_decision' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * The numbering never goes down: the next number cannot be lower than the
     * one that follows the last work order already numbered.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $last = WorkshopSettings::lastNumber();

                if ($last > 0 && ! $validator->errors()->has('work_order_start') && (int) $this->input('work_order_start') < $last + 1) {
                    $validator->errors()->add('work_order_start', __('work_orders.settings.start_not_lower', ['last' => $last, 'min' => $last + 1]));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'work_order_prefix.regex' => __('work_orders.settings.prefix_invalid'),
            'quote_prefix.regex' => __('work_orders.settings.prefix_invalid'),
            'vat_rate.in' => __('quotes.validation.vat_rate_required'),
            '*.not_regex' => __('work_orders.validation.no_control'),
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
