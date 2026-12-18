<?php

namespace App\Actions\WorkOrders;

use App\Actions\Devices\CreateDevice;
use App\Enums\DevicePasswordType;
use App\Models\CommonFault;
use App\Models\Device;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\IntakeChecklist;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edits the intake data of an open work order whose client still exists
 * (docs 4.3): problem, faults, checklist (decision D6: editable while open,
 * the log keeps the changes), accessories, condition, backup, password, who
 * brought it, notice, and the device (of the same client; never the client).
 * Absent keys are left untouched. The printed receipt does not change until
 * it is regenerated.
 */
class UpdateWorkOrderIntake
{
    public function __construct(private readonly CreateDevice $createDevice) {}

    /**
     * @param  array<string, mixed>  $data  validated (see UpdateWorkOrderIntakeRequest)
     */
    public function handle(User $actor, WorkOrder $order, array $data): WorkOrder
    {
        return DB::transaction(function () use ($order, $data) {
            $locked = WorkOrderTransition::lock($order);
            $device = $this->resolveDevice($locked, $data);
            $typeChanged = $device->device_type_id !== $locked->device->device_type_id;

            $changes = Arr::only($data, [
                'problem_description', 'brought_by_name', 'brought_by_phone', 'accessories_other',
                'physical_condition', 'data_backup_authorized', 'notify_client',
            ]);

            foreach (['brought_by_name', 'brought_by_phone', 'accessories_other', 'physical_condition'] as $field) {
                if (array_key_exists($field, $changes)) {
                    $changes[$field] = is_string($changes[$field]) && trim($changes[$field]) !== '' ? trim($changes[$field]) : null;
                }
            }

            if (array_key_exists('problem_description', $changes)) {
                $changes['problem_description'] = trim((string) $changes['problem_description']);
            }

            if (array_key_exists('accessories', $data)) {
                $changes['accessories'] = $this->accessories((array) $data['accessories']);
            }

            if (array_key_exists('reported_fault_ids', $data)) {
                $changes['reported_faults'] = $this->faults((array) $data['reported_fault_ids']);
            }

            if (array_key_exists('intake_checklist', $data) || $typeChanged) {
                $template = $typeChanged ? IntakeChecklist::templateOf($device->type) : IntakeChecklist::templateOfOrder($locked);
                $changes['intake_checklist'] = IntakeChecklist::build($template, (array) ($data['intake_checklist'] ?? []));
            }

            $changes['device_id'] = $device->id;

            if (! empty($data['remove_device_password'])) {
                $changes['device_password'] = null;
                $changes['device_password_type'] = null;
            } elseif (filled($data['device_password'] ?? null) && filled($data['device_password_type'] ?? null)) {
                $changes['device_password'] = (string) $data['device_password'];
                $changes['device_password_type'] = DevicePasswordType::from((string) $data['device_password_type']);
            }

            $locked->fill($changes)->save();

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveDevice(WorkOrder $order, array $data): Device
    {
        $order->loadMissing('device.type');

        if (filled($data['device'] ?? null) && is_array($data['device'])) {
            return $this->createDevice->handle([
                ...Arr::only($data['device'], (new Device)->getFillable()),
                'client_id' => $order->client_id,
            ])->load('type');
        }

        if (! filled($data['device_id'] ?? null) || (int) $data['device_id'] === $order->device_id) {
            return $order->device;
        }

        $device = Device::query()->sharedLock()->with('type')->where('client_id', $order->client_id)->find($data['device_id']);

        if ($device === null) {
            throw ValidationException::withMessages(['device_id' => __('work_orders.validation.device_of_other_client')]);
        }

        return $device;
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

    /**
     * @param  array<int, mixed>  $ids
     * @return list<array{id: int, name: string}>|null
     */
    private function faults(array $ids): ?array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $names = CommonFault::query()->whereIn('id', $ids)->pluck('name', 'id');

        return collect($ids)
            ->filter(fn (int $id) => $names->has($id))
            ->map(fn (int $id) => ['id' => $id, 'name' => $names[$id]])
            ->values()
            ->all() ?: null;
    }
}
