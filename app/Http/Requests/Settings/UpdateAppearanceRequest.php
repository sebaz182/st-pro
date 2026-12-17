<?php

namespace App\Http\Requests\Settings;

use App\Support\BrandTheme;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The theme every user chooses for themselves. It is their own preference, so
 * any signed-in user may send it; "brand" is checked by UpdateUserTheme.
 */
class UpdateAppearanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'theme' => ['required', 'string', Rule::in(BrandTheme::USER_THEMES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['theme' => __('business.attributes.default_theme')];
    }
}
