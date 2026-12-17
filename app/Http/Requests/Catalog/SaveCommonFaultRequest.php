<?php

namespace App\Http\Requests\Catalog;

use App\Models\CommonFault;
use App\Models\DeviceType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create and edit of a common fault. Without device_type_id it applies to
 * every type.
 */
class SaveCommonFaultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('commonFault') ? 'update' : 'create', CommonFault::class);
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
            'name' => ['required', 'string', 'max:100', 'not_regex:/[\x00-\x1F\x7F]/'],
            'device_type_id' => ['nullable', 'integer', Rule::exists(DeviceType::class, 'id')],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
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

    /**
     * @return array<string, mixed>
     */
    public function faultData(): array
    {
        $data = $this->validated();

        if (array_key_exists('sort_order', $data)) {
            $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        }

        return $data;
    }
}
