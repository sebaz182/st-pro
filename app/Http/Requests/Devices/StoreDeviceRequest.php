<?php

namespace App\Http\Requests\Devices;

use App\Actions\Devices\FindDevicesWithSerial;
use App\Models\Client;
use App\Models\Device;
use App\Models\DeviceType;
use App\Rules\Imei;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Validation of a new device of a client (route clients/{client}/devices, or
 * client_id in the body for the intake). UpdateDeviceRequest extends it.
 *
 * - Types that require IMEI: serial_number is the IMEI (15 digits, Luhn), mandatory
 *   unless imei_unavailable=1 (then it is saved empty). Other types: free, optional serial.
 * - A serial already known is a notice, not a block: without confirm_duplicate=1
 *   the request fails with an error on "duplicates" and the list; with it the
 *   device is saved (same pattern as the clients).
 */
class StoreDeviceRequest extends FormRequest
{
    private const NO_CONTROL = 'not_regex:/[\x00-\x1F\x7F]/';

    /** @var list<array<string, mixed>>|null */
    private ?array $duplicates = null;

    public function authorize(): bool
    {
        return $this->user()->can('create', Device::class);
    }

    /**
     * The device being edited (null when creating).
     */
    protected function currentDevice(): ?Device
    {
        return null;
    }

    private function deviceType(): ?DeviceType
    {
        $id = $this->input('device_type_id');

        return is_scalar($id) && ctype_digit((string) $id) ? DeviceType::query()->find((int) $id) : null;
    }

    public function prepareForValidation(): void
    {
        $merge = [];

        foreach (['variant', 'serial_number', 'notes'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $value = trim($value);
                $merge[$field] = $value === '' ? null : $value;
            }
        }

        if ($this->route('client') instanceof Client) {
            $merge['client_id'] = $this->route('client')->getKey();
        }

        if ($this->deviceType()?->requires_imei) {
            if (is_string($merge['serial_number'] ?? null)) {
                // 35-123456 789012 5 and similar: keep the digits.
                $merge['serial_number'] = preg_replace('/[\s\-.]+/', '', $merge['serial_number']);
            }

            if ($this->boolean('imei_unavailable')) {
                $merge['serial_number'] = null;
            }
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $current = $this->currentDevice();
        $type = $this->deviceType();
        // Active, or the one the device already has (editing a device with a deactivated brand).
        $active = fn (?int $keep) => fn ($query) => $query->where(fn ($q) => $q->where('is_active', true)->when($keep, fn ($q2) => $q2->orWhere('id', $keep)));

        return [
            ...$this->clientRules(),
            'device_type_id' => ['required', 'integer', Rule::exists('device_types', 'id')->where($active($current?->device_type_id))],
            'device_brand_id' => ['required', 'integer', Rule::exists('device_brands', 'id')->where($active($current?->device_brand_id))],
            'device_model_id' => [
                'nullable', 'integer',
                Rule::exists('device_models', 'id')
                    ->where('device_brand_id', $this->input('device_brand_id'))
                    ->where('device_type_id', $this->input('device_type_id'))
                    ->where($active($current?->device_model_id)),
            ],
            'variant' => ['nullable', 'string', 'max:150', self::NO_CONTROL],
            'serial_number' => $type?->requires_imei
                ? [Rule::requiredIf(! $this->boolean('imei_unavailable')), 'nullable', 'string', new Imei]
                : ['nullable', 'string', 'max:60', self::NO_CONTROL],
            'imei_unavailable' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirm_duplicate' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function clientRules(): array
    {
        return [
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')->whereNull('deleted_at')],
        ];
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || $this->boolean('confirm_duplicate')) {
                    return;
                }

                $found = app(FindDevicesWithSerial::class)->handle($validator->validated()['serial_number'] ?? null, $this->currentDevice());

                if ($found->isEmpty()) {
                    return;
                }

                $clientId = $this->currentDevice()?->client_id ?? (int) ($validator->validated()['client_id'] ?? 0);
                $this->duplicates = $found->map(fn (Device $device) => $this->knownSerialItem($device, $clientId))->values()->all();

                $validator->errors()->add('duplicates', __('devices.validation.duplicates'));
            },
        ];
    }

    /**
     * Minimum data of a device that already has the serial. The client name
     * only for who may see clients; the link only for who may see devices.
     * Step 4 adds here the previous work orders of the device.
     *
     * @return array<string, mixed>
     */
    protected function knownSerialItem(Device $device, int $clientId): array
    {
        $sameClient = $device->client_id === $clientId;
        $user = $this->user();

        return [
            'id' => $device->id,
            'name' => $device->name,
            'type' => $device->type?->name,
            'serial_number' => $device->serial_number,
            'same_client' => $sameClient,
            'client' => $user->can('view', Client::class)
                ? $device->client?->name
                : __($sameClient ? 'devices.duplicates.this_client' : 'devices.duplicates.other_client'),
            'url' => $user->can('view', Device::class) ? route('devices.show', $device) : null,
        ];
    }

    protected function failedValidation($validator): void
    {
        if ($this->duplicates === null) {
            parent::failedValidation($validator);
        }

        if ($this->expectsJson()) {
            throw new HttpResponseException(response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors()->messages(),
                'duplicates' => $this->duplicates,
            ], 422));
        }

        // Inertia errors are plain strings: the list travels in the flash
        // (the controller of the form sends it as the "duplicates" prop).
        if ($this->hasSession()) {
            $this->session()->flash('duplicates', $this->duplicates);
        }

        throw (new ValidationException($validator))
            ->errorBag($this->errorBag)
            ->redirectTo($this->getRedirectUrl());
    }

    /**
     * Fields to save (without the flags).
     *
     * @return array<string, mixed>
     */
    public function deviceData(): array
    {
        return $this->safe()->except(['confirm_duplicate', 'imei_unavailable']);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $requiresImei = (bool) $this->deviceType()?->requires_imei;

        return [
            'client_id.exists' => __('devices.validation.client_gone'),
            'device_type_id.exists' => __('devices.validation.type_inactive'),
            'device_brand_id.exists' => __('devices.validation.brand_inactive'),
            'device_model_id.exists' => __('devices.validation.model_mismatch'),
            'serial_number.required' => __('devices.validation.imei_required'),
            'serial_number.max' => __('validation.max.string', ['attribute' => __($requiresImei ? 'devices.attributes.imei' : 'devices.attributes.serial_number'), 'max' => 60]),
            'variant.not_regex' => __('devices.validation.no_control'),
            'serial_number.not_regex' => __('devices.validation.no_control'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...__('devices.attributes'),
            'serial_number' => __($this->deviceType()?->requires_imei ? 'devices.attributes.imei' : 'devices.attributes.serial_number'),
        ];
    }
}
