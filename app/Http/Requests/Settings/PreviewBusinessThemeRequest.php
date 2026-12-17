<?php

namespace App\Http\Requests\Settings;

use App\Models\BusinessProfile;
use App\Support\ThemePalette;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Live preview of the colors before saving: same shape as the theme of the
 * business form, but nothing is required (missing colors take the neutral ones).
 */
class PreviewBusinessThemeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', BusinessProfile::class);
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('brand_color'))) {
            $merge['brand_color'] = strtolower(trim($this->input('brand_color')));
        }

        if (is_array($this->input('theme'))) {
            $merge['theme'] = array_map(fn (mixed $v) => is_string($v) ? strtolower(trim($v)) : $v, $this->input('theme'));
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'brand_color' => ['nullable', 'regex:/^#[0-9a-f]{6}$/'],
            'theme' => ['nullable', 'array'],
            'theme.base' => ['nullable', Rule::in(ThemePalette::BASES)],
            ...collect(ThemePalette::COLOR_KEYS)->mapWithKeys(fn (string $key) => ["theme.{$key}" => ['nullable', 'regex:/^#[0-9a-f]{6}$/']])->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('business.attributes');
    }
}
