<?php

namespace App\Http\Requests\Catalog;

use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * On the fly creation of a brand (route "catalog.brands.quick") or of a model
 * (route "catalog.models.quick"). Always answers JSON.
 */
class QuickStoreCatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('quickCreate', $this->isModel() ? DeviceModel::class : DeviceBrand::class);
    }

    public function expectsJson(): bool
    {
        return true;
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
        $name = ['required', 'string', 'not_regex:/[\x00-\x1F\x7F]/', 'regex:/[\p{L}\p{N}]/u'];

        if (! $this->isModel()) {
            return ['name' => [...$name, 'max:100']];
        }

        $active = fn ($query) => $query->where('is_active', true);

        return [
            'name' => [...$name, 'max:150'],
            'device_brand_id' => ['required', 'integer', Rule::exists('device_brands', 'id')->where($active)],
            'device_type_id' => ['required', 'integer', Rule::exists('device_types', 'id')->where($active)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.not_regex' => __('catalog.validation.no_control'),
            'name.regex' => __('catalog.validation.name_invalid'),
            'device_brand_id.exists' => __('catalog.validation.brand_inactive'),
            'device_type_id.exists' => __('catalog.validation.type_inactive'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('catalog.attributes');
    }

    private function isModel(): bool
    {
        return $this->routeIs('catalog.models.quick');
    }
}
