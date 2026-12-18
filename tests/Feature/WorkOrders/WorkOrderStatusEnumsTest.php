<?php

use App\Enums\ChecklistResult;
use App\Enums\DevicePasswordType;
use App\Enums\DocumentKind;
use App\Enums\WorkOrderOutcome;
use App\Enums\WorkOrderStatus;
use App\Models\WorkOrder;

test('cada estado, resultado y tipo tiene su texto en español', function () {
    foreach (WorkOrderStatus::cases() as $status) {
        expect($status->label())->not->toStartWith('work_orders.')
            ->and($status->clientText())->not->toStartWith('work_orders.');
    }

    foreach (WorkOrderOutcome::cases() as $outcome) {
        expect($outcome->label())->not->toStartWith('work_orders.');
    }

    foreach (DevicePasswordType::cases() as $type) {
        expect($type->label())->not->toStartWith('work_orders.');
    }

    foreach (ChecklistResult::cases() as $result) {
        expect($result->label())->not->toStartWith('work_orders.');
    }

    expect(DocumentKind::IntakeReceipt->label())->toBe('Comprobante de ingreso');
});

test('el modelo castea estado, resultado y tipo de contraseña a enums', function () {
    $order = WorkOrder::factory()->readyForPickup()->withDevicePassword('pattern', '1-5-9-6')->create();
    $fresh = $order->fresh();

    expect($fresh->status)->toBe(WorkOrderStatus::ReadyForPickup)
        ->and($fresh->outcome)->toBe(WorkOrderOutcome::Repaired)
        ->and($fresh->device_password_type)->toBe(DevicePasswordType::Pattern);
});

test('la factory crea una OT en cada estado con su enum', function () {
    foreach (['received', 'inDiagnosis', 'awaitingApproval', 'inRepair', 'waitingParts', 'readyForPickup', 'delivered', 'abandoned', 'cancelled'] as $state) {
        expect(WorkOrder::factory()->{$state}()->create()->fresh()->status)->toBeInstanceOf(WorkOrderStatus::class);
    }
});
