<?php

namespace Database\Factories;

use App\Enums\DevicePasswordType;
use App\Enums\WorkOrderOutcome;
use App\Enums\WorkOrderStatus;
use App\Models\Client;
use App\Models\Device;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\PublicToken;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Work orders in any state, including the ones the interface does not reach
 * yet (in_repair, waiting_parts, awaiting_approval, delivered, abandoned). The
 * factory only writes rows: it does not number through NextSequenceValue nor
 * create the timeline, so tests that need them use the actions.
 *
 * @extends Factory<WorkOrder>
 */
class WorkOrderFactory extends Factory
{
    private static int $number = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $received = now()->subDays(fake()->numberBetween(0, 10));
        $token = PublicToken::generate();

        return [
            // Same client for the work order and its device.
            'number' => $this->nextNumber(),
            'client_id' => Client::factory(),
            'device_id' => fn (array $attrs) => Device::factory()->forClient(Client::findOrFail($attrs['client_id']))->create()->id,
            'technician_id' => null,
            'status' => WorkOrderStatus::Received,
            'outcome' => null,
            'status_changed_at' => $received,
            'received_at' => $received,
            'brought_by_name' => null,
            'brought_by_phone' => null,
            'problem_description' => fake()->randomElement([
                'No enciende y no carga con ningún cargador.',
                'La pantalla se rompió por una caída.',
                'Se reinicia sola y se calienta mucho.',
                'No levanta el sistema operativo.',
                'La batería dura una hora y se hincha.',
                'No detecta la tarjeta SIM.',
            ]),
            'reported_faults' => null,
            'intake_checklist' => [
                ['key' => 'screen', 'label' => 'Pantalla', 'result' => 'works', 'note' => null],
                ['key' => 'charging', 'label' => 'Carga', 'result' => 'fails', 'note' => null],
                ['key' => 'audio', 'label' => 'Audio', 'result' => 'untested', 'note' => null],
            ],
            'accessories' => ['Cargador'],
            'accessories_other' => null,
            'physical_condition' => 'Rayones leves en la carcasa.',
            'data_backup_authorized' => false,
            'device_password' => null,
            'device_password_type' => null,
            'device_password_erased_at' => null,
            'diagnosis_fee' => 0,
            'diagnosis_fee_note' => null,
            'notify_client' => true,
            'pickup_code' => null,
            'public_token' => $token['token'],
            'public_token_hash' => $token['hash'],
            'public_token_created_at' => $received,
        ];
    }

    private function nextNumber(): int
    {
        // Above any number a test sets by hand and unique within the process.
        return 100000 + ++self::$number;
    }

    public function forClient(Client $client): static
    {
        return $this->state(fn () => [
            'client_id' => $client->id,
            'device_id' => Device::factory()->forClient($client),
        ]);
    }

    public function forDevice(Device $device): static
    {
        return $this->state(fn () => ['client_id' => $device->client_id, 'device_id' => $device->id]);
    }

    public function withTechnician(?User $technician = null): static
    {
        return $this->state(fn () => ['technician_id' => $technician?->id ?? User::factory()->technician()]);
    }

    public function withDevicePassword(DevicePasswordType|string $type = DevicePasswordType::Pin, string $value = '1234'): static
    {
        return $this->state(fn () => ['device_password' => $value, 'device_password_type' => $type]);
    }

    public function withPickupCode(string $code = 'K7M4P2'): static
    {
        return $this->state(fn () => ['pickup_code' => $code]);
    }

    public function withDiagnosisFee(float $amount = 5000): static
    {
        return $this->state(fn () => ['diagnosis_fee' => $amount]);
    }

    /** Estimated delivery date already past, in a state that counts as overdue. */
    public function overdue(): static
    {
        return $this->state(fn () => ['estimated_delivery_on' => now()->subDays(3)->toDateString()]);
    }

    public function received(): static
    {
        return $this->inStatus(WorkOrderStatus::Received);
    }

    public function inDiagnosis(): static
    {
        return $this->inStatus(WorkOrderStatus::InDiagnosis, [
            'technician_id' => User::factory()->technician(),
        ]);
    }

    public function awaitingApproval(): static
    {
        return $this->inStatus(WorkOrderStatus::AwaitingApproval, [
            'technician_id' => User::factory()->technician(),
            'diagnosis' => 'Placa de carga dañada. Se recomienda reemplazo del conector.',
            'diagnosed_at' => now()->subDay(),
            'estimated_delivery_on' => now()->addDays(5)->toDateString(),
        ]);
    }

    public function inRepair(): static
    {
        return $this->inStatus(WorkOrderStatus::InRepair, [
            'technician_id' => User::factory()->technician(),
            'diagnosis' => 'Conector de carga dañado.',
            'diagnosed_at' => now()->subDays(2),
            'estimated_delivery_on' => now()->addDays(3)->toDateString(),
        ]);
    }

    public function waitingParts(): static
    {
        return $this->inStatus(WorkOrderStatus::WaitingParts, [
            'technician_id' => User::factory()->technician(),
            'diagnosis' => 'Pantalla rota, se pidió el repuesto.',
            'diagnosed_at' => now()->subDays(3),
            'estimated_delivery_on' => now()->addDays(7)->toDateString(),
        ]);
    }

    public function readyForPickup(WorkOrderOutcome|string $outcome = WorkOrderOutcome::Repaired): static
    {
        return $this->inStatus(WorkOrderStatus::ReadyForPickup, [
            'outcome' => $outcome,
            'technician_id' => User::factory()->technician(),
            'diagnosis' => 'Conector de carga dañado.',
            'diagnosed_at' => now()->subDays(3),
            'work_performed' => 'Se reemplazó el conector de carga y se probó el equipo.',
            'ready_at' => now(),
        ]);
    }

    public function delivered(): static
    {
        return $this->inStatus(WorkOrderStatus::Delivered, [
            'outcome' => WorkOrderOutcome::Repaired,
            'technician_id' => User::factory()->technician(),
            'diagnosis' => 'Conector de carga dañado.',
            'diagnosed_at' => now()->subDays(5),
            'work_performed' => 'Se reemplazó el conector de carga.',
            'ready_at' => now()->subDays(2),
            'device_password_erased_at' => now(),
        ]);
    }

    public function abandoned(): static
    {
        return $this->inStatus(WorkOrderStatus::Abandoned, [
            'outcome' => WorkOrderOutcome::Repaired,
            'diagnosis' => 'Conector de carga dañado.',
            'diagnosed_at' => now()->subDays(100),
            'work_performed' => 'Se reemplazó el conector de carga.',
            'ready_at' => now()->subDays(95),
            'device_password_erased_at' => now(),
        ]);
    }

    public function cancelled(string $reason = 'El cliente se arrepintió del ingreso.'): static
    {
        return $this->inStatus(WorkOrderStatus::Cancelled, [
            'cancelled_at' => now(),
            'cancelled_by' => User::factory(),
            'cancel_reason' => $reason,
            'device_password_erased_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function inStatus(WorkOrderStatus $status, array $extra = []): static
    {
        return $this->state(fn () => ['status' => $status, 'status_changed_at' => now(), ...$extra]);
    }
}
