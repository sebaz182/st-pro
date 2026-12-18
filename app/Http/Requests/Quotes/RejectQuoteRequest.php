<?php

namespace App\Http\Requests\Quotes;

use App\Enums\QuoteDecisionChannel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Rejection registered by the staff: channel (never the public link) and an optional reason.
 */
class RejectQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('decide', $this->route('quote'));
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
            'channel' => ['required', 'string', Rule::in(QuoteDecisionChannel::staffValues())],
            'reason' => ['nullable', 'string', 'max:500', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['reason.not_regex' => __('quotes.validation.no_control')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('quotes.attributes');
    }
}
