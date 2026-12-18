<?php

namespace App\Http\Requests\Quotes;

use App\Enums\QuoteDecisionChannel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Acceptance registered by the staff: channel (never the public link) and, for
 * an expired quote, the confirmation that it is accepted out of term.
 */
class AcceptQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('decide', $this->route('quote'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'channel' => ['required', 'string', Rule::in(QuoteDecisionChannel::staffValues())],
            'accept_late' => ['sometimes', 'boolean'],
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
