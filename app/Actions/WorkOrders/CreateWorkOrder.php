<?php

namespace App\Actions\WorkOrders;

use App\Actions\Devices\CreateDevice;
use App\Actions\Support\NextSequenceValue;
use App\Enums\DevicePasswordType;
use App\Enums\WorkOrderStatus;
use App\Models\Client;
use App\Models\CommonFault;
use App\Models\Device;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderStatusChange;
use App\Support\AppSettings;
use App\Support\IntakeChecklist;
use App\Support\PickupCode;
use App\Support\PublicToken;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Intake of a device (docs/modulos/ordenes-de-trabajo.md 6.1), all in one
 * transaction: the client and the device are checked again under lock (the
 * device must belong to the client), a new device is created, the number is
 * taken from the sequence (a rollback gives it back: no gaps), checklist and
 * faults are copied as a snapshot, the fee is fixed from the settings and the
 * pickup code and the public token are generated.
 *
 * The intake receipt (PDF) is generated inside this same transaction: if it
 * fails, the work order and its number are rolled back.
 */
class CreateWorkOrder
{
    public function __construct(
        private readonly CreateDevice $createDevice,
        private readonly NextSequenceValue $nextSequenceValue,
        private readonly GenerateIntakeReceipt $generateIntakeReceipt,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated: client_id, device_id | device (new), problem_description,
     *                                      reported_fault_ids, intake_checklist, accessories, accessories_other,
     *                                      physical_condition, data_backup_authorized, device_password(+_type),
     *                                      brought_by_name/phone, diagnosis_fee(+_note), notify_client
     */
    public function handle(User $actor, array $data): WorkOrder
    {
        $settings = AppSettings::instance();

        return DB::transaction(function () use ($actor, $data, $settings) {
            $client = Client::query()->sharedLock()->find($data['client_id'] ?? 0);

            if ($client === null) {
                throw ValidationException::withMessages(['client_id' => __('devices.validation.client_gone')]);
            }

            $device = $this->resolveDevice($client, $data);

            $configuredFee = round((float) $settings->get('workshop.diagnosis_fee', 0), 2);
            $fee = isset($data['diagnosis_fee']) ? round((float) $data['diagnosis_fee'], 2) : $configuredFee;
            $feeChanged = abs($fee - $configuredFee) > 0.004;

            $token = PublicToken::generate();
            $hasPassword = filled($data['device_password'] ?? null) && ($data['device_password_type'] ?? null) !== null;

            $order = new WorkOrder;
            $order->fill([
                'client_id' => $client->id,
                'device_id' => $device->id,
                'problem_description' => trim((string) $data['problem_description']),
                'reported_faults' => $this->faultsSnapshot($data['reported_fault_ids'] ?? []),
                'intake_checklist' => IntakeChecklist::build(IntakeChecklist::templateOf($device->type), $data['intake_checklist'] ?? []),
                'accessories' => $this->accessories($data['accessories'] ?? []),
                'accessories_other' => $this->nullable($data['accessories_other'] ?? null),
                'physical_condition' => $this->nullable($data['physical_condition'] ?? null),
                'data_backup_authorized' => (bool) ($data['data_backup_authorized'] ?? false),
                'brought_by_name' => $this->nullable($data['brought_by_name'] ?? null),
                'brought_by_phone' => $this->nullable($data['brought_by_phone'] ?? null),
                'diagnosis_fee_note' => $feeChanged ? $this->nullable($data['diagnosis_fee_note'] ?? null) : null,
                'notify_client' => (bool) ($data['notify_client'] ?? true),
                'device_password' => $hasPassword ? (string) $data['device_password'] : null,
                'device_password_type' => $hasPassword ? DevicePasswordType::from((string) $data['device_password_type']) : null,
            ]);
            $order->forceFill([
                'number' => $this->nextSequenceValue->handle('work_orders', (int) $settings->get('numbering.work_order_start', 1)),
                'status' => WorkOrderStatus::Received,
                'status_changed_at' => now(),
                'received_at' => now(),
                'diagnosis_fee' => $fee,
                'pickup_code' => $settings->bool('workshop.pickup_code_enabled', true) ? PickupCode::generate() : null,
                'public_token' => $token['token'],
                'public_token_hash' => $token['hash'],
                'public_token_created_at' => now(),
            ])->save();

            WorkOrderStatusChange::query()->create([
                'work_order_id' => $order->id,
                'from_status' => null,
                'to_status' => WorkOrderStatus::Received->value,
                'changed_by' => $actor->id,
            ]);

            // Who received it, even when there is no authenticated session.
            $order->setRelation('creator', $actor);
            $this->generateIntakeReceipt->handle($actor, $order);

            return $order;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveDevice(Client $client, array $data): Device
    {
        if (filled($data['device_id'] ?? null)) {
            $device = Device::query()->sharedLock()->with('type')->where('client_id', $client->id)->find($data['device_id']);

            if ($device === null) {
                throw ValidationException::withMessages(['device_id' => __('work_orders.validation.device_of_other_client')]);
            }

            return $device;
        }

        if (! is_array($data['device'] ?? null)) {
            throw ValidationException::withMessages(['device_id' => __('work_orders.validation.device_required')]);
        }

        return $this->createDevice->handle([...Arr::only($data['device'], (new Device)->getFillable()), 'client_id' => $client->id])->load('type');
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<array{id: int, name: string}>|null
     */
    private function faultsSnapshot(array $ids): ?array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            return null;
        }

        $faults = CommonFault::query()->whereIn('id', $ids)->pluck('name', 'id');

        return collect($ids)
            ->filter(fn (int $id) => $faults->has($id))
            ->map(fn (int $id) => ['id' => $id, 'name' => $faults[$id]])
            ->values()
            ->all() ?: null;
    }

    /**
     * @param  array<int, mixed>  $accessories
     * @return list<string>|null
     */
    private function accessories(array $accessories): ?array
    {
        $clean = array_values(array_unique(array_filter(
            array_map(fn ($item) => is_string($item) ? trim($item) : '', $accessories),
            fn (string $item) => $item !== '',
        )));

        return $clean === [] ? null : $clean;
    }

    private function nullable(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
