<?php

namespace App\Http\Requests\Catalog;

use App\Models\DeviceBrand;
use App\Support\ClientNameNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create and edit of a brand. The name is deduplicated by name_normalized
 * ("Samsung", "samsung " and "SAMSUNG." are the same brand).
 */
class SaveDeviceBrandRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('deviceBrand') ? 'update' : 'create', DeviceBrand::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', 'not_regex:/[\x00-\x1F\x7F]/', $this->uniqueNormalized(...)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.not_regex' => __('catalog.validation.no_control')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('catalog.attributes');
    }

    private function uniqueNormalized(string $attribute, mixed $value, Closure $fail): void
    {
        $normalized = ClientNameNormalizer::normalize((string) $value);

        if ($normalized === '') {
            $fail(__('catalog.validation.name_invalid'));

            return;
        }

        $exists = DeviceBrand::query()
            ->where('name_normalized', $normalized)
            ->when($this->route('deviceBrand'), fn ($query, DeviceBrand $brand) => $query->whereKeyNot($brand->getKey()))
            ->exists();

        if ($exists) {
            $fail(__('catalog.validation.brand_taken'));
        }
    }
}
