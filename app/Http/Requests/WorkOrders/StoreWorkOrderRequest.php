<?php

namespace App\Http\Requests\WorkOrders;

use App\Enums\ChecklistResult;
use App\Enums\DevicePasswordType;
use App\Http\Requests\Devices\StoreDeviceRequest;
use App\Models\Device;
use App\Models\DeviceType;
use App\Models\WorkOrder;
use App\Support\AppSettings;
use App\Support\IntakeChecklist;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Intake of a work order (docs/modulos/ordenes-de-trabajo.md 6.2). The
 * device is one of the client's (device_id) or a new one (block "device"
 * with the rules of devices.store, validated by StoreDeviceRequest itself).
 * UpdateWorkOrderIntakeRequest extends it.
 */
class StoreWorkOrderRequest extends FormRequest
{
    protected const NO_CONTROL = 'not_regex:/[\x00-\x1F\x7F]/';

    /** Control characters except line breaks and tabs, for free text. */
    protected const NO_CONTROL_TEXT = 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

    /** @var array<string, mixed>|null */
    private ?array $newDevice = null;

    public function authorize(): bool
    {
        return $this->user()->can('create', WorkOrder::class);
    }

    /**
     * The work order being edited (null when creating).
     */
    protected function currentOrder(): ?WorkOrder
    {
        return null;
    }

    protected function clientId(): ?int
    {
        $id = $this->input('client_id');

        return is_scalar($id) && ctype_digit((string) $id) ? (int) $id : null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['problem_description', 'accessories_other', 'physical_condition', 'brought_by_name', 'brought_by_phone', 'diagnosis_fee_note', 'device_password_type'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $value = trim($value);
                $merge[$field] = $value === '' ? null : $value;
            }
        }

        if ($this->input('device_password') === '') {
            $merge['device_password'] = null;
        }

        if ($this->input('diagnosis_fee') === '') {
            $merge['diagnosis_fee'] = null;
        }

        if (blank($this->input('device_id'))) {
            $merge['device_id'] = null;
        }

        $this->merge($merge);
    }

    /**
     * Type of the device the work order is about (existing, new or, when editing, the current one).
     */
    protected function deviceType(): ?DeviceType
    {
        $deviceId = $this->input('device_id');

        if (is_scalar($deviceId) && ctype_digit((string) $deviceId)) {
            return Device::query()->with('type')->where('client_id', $this->clientId())->find((int) $deviceId)?->type;
        }

        $device = $this->input('device');

        if (is_array($device)) {
            $typeId = $device['device_type_id'] ?? null;

            return is_scalar($typeId) && ctype_digit((string) $typeId) ? DeviceType::query()->find((int) $typeId) : null;
        }

        return $this->currentOrder()?->device?->type;
    }

    /**
     * Checklist items the input may refer to: the saved snapshot while the
     * type does not change (labels stay), otherwise the list of the type.
     *
     * @return list<array{key: string, label: string}>
     */
    protected function checklistTemplate(): array
    {
        $type = $this->deviceType();
        $order = $this->currentOrder();

        if ($order !== null && $type?->id === $order->device?->device_type_id) {
            return IntakeChecklist::templateOfOrder($order);
        }

        return IntakeChecklist::templateOf($type);
    }

    /**
     * @return list<string>
     */
    protected function allowedAccessories(): array
    {
        return array_values(array_unique([
            ...array_filter((array) $this->deviceType()?->accessory_options, 'is_string'),
            ...($this->currentOrder()?->accessories ?? []),
        ]));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $keys = array_column($this->checklistTemplate(), 'key');

        return [
            ...$this->clientRules(),
            'device_id' => [
                'nullable', 'integer', ...$this->deviceRequiredRules('device'),
                Rule::exists('devices', 'id')->where('client_id', $this->clientId())->whereNull('deleted_at'),
            ],
            'device' => ['nullable', 'array', ...$this->deviceRequiredRules('device_id')],
            'problem_description' => ['required', 'string', 'max:2000', self::NO_CONTROL_TEXT],
            'reported_fault_ids' => ['nullable', 'array', 'max:20'],
            'reported_fault_ids.*' => ['integer', Rule::exists('common_faults', 'id')],
            'intake_checklist' => ['nullable', 'array', 'max:60'],
            'intake_checklist.*' => ['array'],
            'intake_checklist.*.key' => ['required', 'string', Rule::in($keys)],
            'intake_checklist.*.result' => ['nullable', 'string', Rule::in(ChecklistResult::values())],
            'intake_checklist.*.note' => ['nullable', 'string', 'max:255', self::NO_CONTROL],
            'accessories' => ['nullable', 'array', 'max:40'],
            'accessories.*' => ['string', 'max:100', self::NO_CONTROL, Rule::in($this->allowedAccessories())],
            'accessories_other' => ['nullable', 'string', 'max:255', self::NO_CONTROL],
            'physical_condition' => ['nullable', 'string', 'max:1000', self::NO_CONTROL_TEXT],
            'data_backup_authorized' => ['sometimes', 'boolean'],
            'device_password_type' => ['nullable', Rule::enum(DevicePasswordType::class)],
            'device_password' => [
                Rule::requiredIf($this->passwordRequired()),
                'nullable', 'string', 'max:255', $this->passwordRule(),
            ],
            'brought_by_name' => ['nullable', 'string', 'max:150', self::NO_CONTROL],
            'brought_by_phone' => ['nullable', 'string', 'max:30', self::NO_CONTROL],
            'notify_client' => ['sometimes', 'boolean'],
            ...$this->feeRules(),
        ];
    }

    /**
     * One of device_id and device must come (when editing, none: the device stays).
     *
     * @return list<string>
     */
    protected function deviceRequiredRules(string $other): array
    {
        return ["required_without:{$other}"];
    }

    /**
     * A password type without its value is a mistake when creating.
     */
    protected function passwordRequired(): bool
    {
        return filled($this->input('device_password_type'));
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
     * The fee is copied from the settings; a different amount needs a note.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function feeRules(): array
    {
        $configured = round((float) AppSettings::instance()->get('workshop.diagnosis_fee', 0), 2);
        $differs = is_numeric($this->input('diagnosis_fee'))
            && abs(round((float) $this->input('diagnosis_fee'), 2) - $configured) > 0.004;

        return [
            'diagnosis_fee' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'diagnosis_fee_note' => [Rule::requiredIf($differs), 'nullable', 'string', 'max:255', self::NO_CONTROL],
        ];
    }

    /**
     * PIN: digits. Pattern: 4 to 9 different dots of the 3x3 grid ("1-5-9-6").
     * Password: free text without control characters.
     */
    private function passwordRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! is_string($value) || $value === '') {
                return;
            }

            $valid = match ($this->input('device_password_type')) {
                DevicePasswordType::Pin->value => preg_match('/\A\d{4,16}\z/', $value) === 1,
                DevicePasswordType::Pattern->value => $this->isValidPattern($value),
                default => preg_match('/[\x00-\x1F\x7F]/', $value) !== 1,
            };

            if (! $valid) {
                $fail(__('work_orders.validation.password_'.($this->input('device_password_type') ?: 'password')));
            }
        };
    }

    private function isValidPattern(string $value): bool
    {
        if (preg_match('/\A[1-9](-[1-9]){3,8}\z/', $value) !== 1) {
            return false;
        }

        $dots = explode('-', $value);

        return count($dots) === count(array_unique($dots));
    }

    /**
     * Whether the checklist must be complete: only when creating.
     */
    protected function checklistRequired(): bool
    {
        return AppSettings::instance()->bool('workshop.intake_checklist_required');
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $this->validateNewDevice($validator);
                $this->validateChecklistComplete($validator);
            },
        ];
    }

    private function validateChecklistComplete(Validator $validator): void
    {
        if (! $this->checklistRequired() || $validator->errors()->has('intake_checklist.*')) {
            return;
        }

        $template = $this->checklistTemplate();
        $built = IntakeChecklist::build($template, (array) $this->input('intake_checklist', []));

        if ($template !== [] && in_array(null, array_column($built, 'result'), true)) {
            $validator->errors()->add('intake_checklist', __('work_orders.validation.checklist_incomplete'));
        }
    }

    /**
     * A new device goes through the rules (and the known serial notice) of
     * StoreDeviceRequest; its errors come back under "device.<field>".
     */
    private function validateNewDevice(Validator $validator): void
    {
        $device = $this->input('device');

        if (filled($this->input('device_id')) || ! is_array($device) || $this->clientId() === null || $validator->errors()->has('client_id')) {
            return;
        }

        $sub = StoreDeviceRequest::createFrom($this);
        $sub->replace([...$device, 'client_id' => $this->clientId()]);
        // The notice of a known serial travels in the flash, never as JSON.
        $sub->headers->set('Accept', 'text/html');
        $sub->headers->remove('X-Requested-With');
        $sub->setContainer(app())->setRedirector(app('redirect'));

        try {
            $sub->validateResolved();
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $validator->errors()->add($field === 'duplicates' ? 'duplicates' : "device.{$field}", $message);
                }
            }

            return;
        }

        $this->newDevice = $sub->deviceData();
    }

    /**
     * Data for the action: validated fields plus the new device block, if any.
     *
     * @return array<string, mixed>
     */
    public function workOrderData(): array
    {
        $data = $this->safe()->except(['device', 'device_id']);
        $data['device_id'] = $this->input('device_id');
        $data['device'] = $this->newDevice;

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'client_id.exists' => __('devices.validation.client_gone'),
            'device_id.exists' => __('work_orders.validation.device_of_other_client'),
            'device_id.required_without' => __('work_orders.validation.device_required'),
            'device.required_without' => __('work_orders.validation.device_required'),
            'intake_checklist.*.key.in' => __('work_orders.validation.checklist_key'),
            'accessories.*.in' => __('work_orders.validation.accessory_unknown'),
            'device_password.required' => __('work_orders.validation.password_required'),
            'diagnosis_fee_note.required' => __('work_orders.validation.fee_note_required'),
            'problem_description.not_regex' => __('work_orders.validation.no_control'),
            'physical_condition.not_regex' => __('work_orders.validation.no_control'),
            'accessories_other.not_regex' => __('work_orders.validation.no_control'),
            'brought_by_name.not_regex' => __('work_orders.validation.no_control'),
            'brought_by_phone.not_regex' => __('work_orders.validation.no_control'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('work_orders.attributes');
    }
}
