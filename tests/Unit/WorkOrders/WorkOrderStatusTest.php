<?php

use App\Enums\WorkOrderStatus as S;

/*
 * Transition table of docs/proyecto.md 7.2: the enum holds all of it, the
 * actions of each step then add their own conditions.
 */

const ALLOWED_TRANSITIONS = [
    'received' => ['in_diagnosis', 'ready_for_pickup', 'cancelled'],
    'in_diagnosis' => ['awaiting_approval', 'in_repair', 'ready_for_pickup', 'cancelled'],
    'awaiting_approval' => ['in_repair', 'ready_for_pickup'],
    'in_repair' => ['awaiting_approval', 'waiting_parts', 'ready_for_pickup'],
    'waiting_parts' => ['in_repair', 'ready_for_pickup'],
    'ready_for_pickup' => ['awaiting_approval', 'delivered', 'abandoned'],
    'abandoned' => ['delivered'],
    'delivered' => [],
    'cancelled' => [],
];

test('la matriz del enum permite exactamente las transiciones del diseño', function () {
    foreach (S::cases() as $from) {
        foreach (S::cases() as $to) {
            $expected = in_array($to->value, ALLOWED_TRANSITIONS[$from->value], true);

            expect($from->canTransitionTo($to))->toBe($expected, "{$from->value} -> {$to->value}");
        }
    }
});

test('entregada y anulada son finales; el resto está abierto', function () {
    expect(S::Delivered->isFinal())->toBeTrue()
        ->and(S::Cancelled->isFinal())->toBeTrue()
        ->and(S::Delivered->isOpen())->toBeFalse()
        ->and(S::Cancelled->isOpen())->toBeFalse();

    foreach ([S::Received, S::InDiagnosis, S::AwaitingApproval, S::InRepair, S::WaitingParts, S::ReadyForPickup, S::Abandoned] as $status) {
        expect($status->isOpen())->toBeTrue()->and($status->isFinal())->toBeFalse();
    }
});

test('los estados finales no tienen salida', function () {
    expect(S::Delivered->nextStatuses())->toBe([])->and(S::Cancelled->nextStatuses())->toBe([]);
});

test('los valores del enum son los de la base', function () {
    expect(S::values())->toBe(['received', 'in_diagnosis', 'awaiting_approval', 'in_repair', 'waiting_parts', 'ready_for_pickup', 'delivered', 'abandoned', 'cancelled']);
});
