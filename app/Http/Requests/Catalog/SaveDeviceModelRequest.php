<?php

namespace App\Http\Requests\Catalog;

use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Support\ClientNameNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create and edit of a model of a brand and type, deduplicated by
 * (brand, type, name_normalized).
 */
class SaveDeviceModelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('deviceModel') ? 'update' : 'create', DeviceModel::class);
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
            'device_brand_id' => ['required', 'integer', Rule::exists(DeviceBrand::class, 'id')],
            'device_type_id' => ['required', 'integer', Rule::exists(DeviceType::class, 'id')],
            'name' => ['required', 'string', 'max:150', 'not_regex:/[\x00-\x1F\x7F]/', $this->uniqueNormalized(...)],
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

        $exists = DeviceModel::query()
            ->where('device_brand_id', $this->input('device_brand_id'))
            ->where('device_type_id', $this->input('device_type_id'))
            ->where('name_normalized', $normalized)
            ->when($this->route('deviceModel'), fn ($query, DeviceModel $model) => $query->whereKeyNot($model->getKey()))
            ->exists();

        if ($exists) {
            $fail(__('catalog.validation.model_taken'));
        }
    }
}
