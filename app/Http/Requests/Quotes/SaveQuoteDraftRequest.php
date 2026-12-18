<?php

namespace App\Http\Requests\Quotes;

use App\Enums\QuoteLineKind;
use App\Enums\VatMode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Draft of a quote: lines, VAT mode and rate and the note for the client.
 * Amounts arrive as strings with a decimal point, never as floats; the totals
 * the browser may send are ignored (the server recalculates them).
 */
class SaveQuoteDraftRequest extends FormRequest
{
    public const MAX_LINES = 50;

    private const AMOUNT = '/\A\d+(\.\d{1,2})?\z/';

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('quote'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('notes_for_client'))) {
            $value = trim($this->input('notes_for_client'));
            $this->merge(['notes_for_client' => $value === '' ? null : $value]);
        }

        if ($this->input('vat_mode') === VatMode::Included->value) {
            $this->merge(['vat_rate' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'lines.*' => ['array'],
            'lines.*.kind' => ['required', Rule::enum(QuoteLineKind::class)],
            'lines.*.description' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'],
            'lines.*.quantity' => ['required', 'string', 'regex:'.self::AMOUNT, 'numeric', 'min:0.01', 'max:9999.99'],
            'lines.*.unit_price' => ['required', 'string', 'regex:'.self::AMOUNT, 'numeric', 'min:0', 'max:99999999.99'],
            'vat_mode' => ['required', Rule::enum(VatMode::class)],
            'vat_rate' => ['nullable', 'required_if:vat_mode,'.VatMode::Itemized->value, 'in:10.5,10.50,21,21.00,27,27.00'],
            'notes_for_client' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.required' => __('quotes.validation.lines_required'),
            'lines.min' => __('quotes.validation.lines_required'),
            'lines.max' => __('quotes.validation.too_many_lines', ['max' => self::MAX_LINES]),
            'lines.*.description.not_regex' => __('quotes.validation.no_control'),
            'lines.*.quantity.regex' => __('quotes.validation.amount_format'),
            'lines.*.unit_price.regex' => __('quotes.validation.amount_format'),
            'vat_rate.required_if' => __('quotes.validation.vat_rate_required'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('quotes.attributes');
    }
}
