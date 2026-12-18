<?php

namespace App\Http\Requests\Quotes;

use App\Support\BusinessClock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Sending dialog: validity (today to 90 days from now) and the estimated
 * delivery date (today or later). Both are optional: the defaults are the
 * configured validity and the date of the work order.
 */
class SendQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('send', $this->route('quote'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $today = BusinessClock::today();

        return [
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addDays(90)->toDateString()],
            'estimated_delivery_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'valid_until.after_or_equal' => __('quotes.validation.valid_until_range'),
            'valid_until.before_or_equal' => __('quotes.validation.valid_until_range'),
            'estimated_delivery_on.after_or_equal' => __('quotes.validation.estimated_delivery_required'),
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
