<?php

namespace App\Http\Requests\Catalog;

use App\Models\DeviceType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (no route model) and edit of a device type. Accessories are a list of
 * texts and the checklist a list of {key?, label}; the stable keys are
 * assigned by SaveDeviceType.
 */
class SaveDeviceTypeRequest extends FormRequest
{
    private const NO_CONTROL = 'not_regex:/[\x00-\x1F\x7F]/';

    public function authorize(): bool
    {
        return $this->user()->can($this->route('deviceType') ? 'update' : 'create', DeviceType::class);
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
        $type = $this->route('deviceType');

        return [
            'name' => ['required', 'string', 'max:100', self::NO_CONTROL, Rule::unique(DeviceType::class, 'name')->ignore($type)],
            'requires_imei' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
            'accessory_options' => ['nullable', 'array', 'max:40'],
            'accessory_options.*' => ['nullable', 'string', 'max:60', self::NO_CONTROL],
            'intake_checklist' => ['nullable', 'array', 'max:40'],
            'intake_checklist.*' => ['array'],
            'intake_checklist.*.label' => ['required', 'string', 'max:80', self::NO_CONTROL],
            'intake_checklist.*.key' => ['nullable', 'string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => __('catalog.validation.type_taken'),
            'name.not_regex' => __('catalog.validation.no_control'),
            'accessory_options.*.not_regex' => __('catalog.validation.no_control'),
            'intake_checklist.*.label.not_regex' => __('catalog.validation.no_control'),
            'intake_checklist.*.label.required' => __('catalog.validation.checklist_label_required'),
        ];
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
    public function typeData(): array
    {
        $data = $this->validated();

        if (array_key_exists('sort_order', $data)) {
            $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        }

        return $data;
    }
}
