<?php

namespace App\Http\Requests\Quotes;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The client's answer from the public link. Public on purpose (the token is
 * checked by the controller). Accepting needs the review checkbox; the revision
 * is the one the client saw. On failure it goes back to the status page by its
 * address (the page sends no Referer, so back() would not work).
 */
class PublicQuoteDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function getRedirectUrl(): string
    {
        return route('public-status.show', ['token' => (string) $this->route('token')]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:1', 'max:1000'],
            'confirmed' => [$this->routeIs('public-quote.accept') ? 'accepted' : 'nullable'],
            'reason' => ['nullable', 'string', 'max:500', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirmed.accepted' => __('quotes.public.confirm_required'),
            'reason.max' => __('validation.max.string', ['attribute' => __('quotes.attributes.reason'), 'max' => 500]),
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
