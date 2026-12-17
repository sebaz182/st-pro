<?php

namespace App\Http\Requests\Settings;

use App\Enums\Province;
use App\Enums\TaxCondition;
use App\Models\BusinessProfile;
use App\Rules\Cuit;
use App\Support\BrandTheme;
use App\Support\ThemePalette;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateBusinessProfileRequest extends FormRequest
{
    private const PHONE_FORMAT = '/^[\d\s+()\-]+$/';

    private const NO_CONTROL = 'not_regex:/[\x00-\x1F\x7F]/';

    public const NETWORKS = ['instagram', 'facebook', 'tiktok', 'x', 'youtube'];

    public function authorize(): bool
    {
        return $this->user()->can('update', BusinessProfile::class);
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['tax_id', 'postal_code', 'email', 'brand_color', 'website', 'currency_code'] as $field) {
            $value = $this->input($field);

            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            $value = trim($value);

            $merge[$field] = match ($field) {
                // Accepts 20-12345678-3; if nothing numeric is left, keep the
                // original so the validation rejects it.
                'tax_id' => preg_replace('/\D+/', '', $value) ?: $value,
                'postal_code' => strtoupper(preg_replace('/\s+/', '', $value)),
                'email', 'brand_color' => strtolower($value),
                'currency_code' => strtoupper($value),
                'website' => preg_match('#^[a-z][a-z0-9+.\-]*://#i', $value) ? $value : 'https://'.$value,
            };
        }

        $theme = $this->input('theme');

        if (is_array($theme)) {
            $merge['theme'] = array_map(
                fn (mixed $value) => is_string($value) ? strtolower(trim($value)) : $value,
                $theme,
            );
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $hex = ['regex:/^#[0-9a-f]{6}$/'];

        return [
            'name' => ['required', 'string', 'max:120', self::NO_CONTROL],
            'legal_name' => ['nullable', 'string', 'max:150', self::NO_CONTROL],
            'tax_id' => ['nullable', 'digits:11', new Cuit],
            'tax_condition' => ['nullable', Rule::in(TaxCondition::businessValues())],
            'street' => ['nullable', 'string', 'max:150', self::NO_CONTROL],
            'city' => ['nullable', 'string', 'max:100', self::NO_CONTROL],
            'province' => ['nullable', Rule::enum(Province::class)],
            'postal_code' => ['nullable', 'regex:/^(\d{4}|[A-Z]\d{4}[A-Z]{3})$/'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:'.self::PHONE_FORMAT, $this->minDigits(...)],
            'whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^\+[\d\s()\-]+$/', $this->minDigits(...)],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'social_media' => ['nullable', 'array'],
            'social_media.*' => ['nullable', 'string', 'max:150'],
            'opening_hours_text' => ['nullable', 'string', 'max:500'],
            'document_footer' => ['nullable', 'string', 'max:2000'],
            'brand_color' => ['nullable', ...$hex],
            'theme_enabled' => ['sometimes', 'boolean'],
            'theme' => ['nullable', 'array', 'required_if:theme_enabled,true,1'],
            'theme.base' => ['required_with:theme', Rule::in(ThemePalette::BASES)],
            ...collect(ThemePalette::COLOR_KEYS)->mapWithKeys(fn (string $key) => ["theme.{$key}" => ['required_with:theme', ...$hex]])->all(),
            'default_theme' => ['nullable', Rule::in(BrandTheme::USER_THEMES)],
            'timezone' => ['required', 'timezone:all'],
            'currency_code' => ['required', 'regex:/^[A-Z]{3}$/'],
            'currency_symbol' => ['required', 'string', 'max:5'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $keys = array_keys((array) $this->input('social_media', []));
                $unknown = array_diff($keys, self::NETWORKS);

                if ($unknown !== []) {
                    $validator->errors()->add('social_media', __('validation.in', ['attribute' => __('business.attributes.social_media')]));
                }

                $themeActive = $this->has('theme_enabled') ? $this->boolean('theme_enabled') : BrandTheme::companyThemeActive();

                if ($this->input('default_theme') === 'brand' && ! $themeActive) {
                    $validator->errors()->add('default_theme', __('business.validation.default_theme_brand'));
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
            'brand_color.regex' => __('business.validation.brand_color'),
            'theme.*.regex' => __('business.validation.theme_color'),
            'theme.required_if' => __('business.validation.theme_required'),
            'postal_code.regex' => __('business.validation.postal_code'),
            'phone.regex' => __('business.validation.phone'),
            'whatsapp.regex' => __('business.validation.whatsapp'),
            'currency_code.regex' => __('business.validation.currency_code'),
            'name.not_regex' => __('business.validation.no_control'),
            'legal_name.not_regex' => __('business.validation.no_control'),
            'street.not_regex' => __('business.validation.no_control'),
            'city.not_regex' => __('business.validation.no_control'),
            'tax_id.digits' => __('validation.cuit'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('business.attributes');
    }

    /**
     * Fields of the business row (the form also sends the default theme of the users).
     *
     * @return array<string, mixed>
     */
    public function profileData(): array
    {
        return $this->safe()->except(['default_theme']);
    }

    private function minDigits(string $attribute, mixed $value, \Closure $fail): void
    {
        if (is_string($value) && strlen(preg_replace('/\D+/', '', $value)) < 6) {
            $fail(__('business.validation.phone'));
        }
    }
}
