<?php

namespace App\Actions\WorkOrders;

use App\Enums\WorkOrderOutcome;
use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;

/**
 * The client takes the device back without repair: received, in_diagnosis or
 * awaiting_approval -> ready_for_pickup with outcome "withdrawn". The reason is optional.
 */
class WithdrawWorkOrder
{
    public function __construct(private readonly WorkOrderTransition $transition) {}

    public function handle(User $actor, WorkOrder $order, ?string $reason = null): WorkOrder
    {
        $reason = $reason === null || trim($reason) === '' ? null : trim($reason);

        return $this->transition->handle(
            $order,
            [WorkOrderStatus::Received, WorkOrderStatus::InDiagnosis, WorkOrderStatus::AwaitingApproval],
            WorkOrderStatus::ReadyForPickup,
            $actor,
            changes: ['ready_at' => now()],
            outcome: WorkOrderOutcome::Withdrawn,
            reason: $reason,
        );
    }
}
