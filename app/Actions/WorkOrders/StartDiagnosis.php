<?php

namespace App\Actions\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;

/**
 * received -> in_diagnosis. Without a technician, whoever takes it gets it
 * assigned if they are a technician (otherwise it stays unassigned).
 */
class StartDiagnosis
{
    public function __construct(private readonly WorkOrderTransition $transition) {}

    public function handle(User $actor, WorkOrder $order): WorkOrder
    {
        return $this->transition->handle(
            $order,
            [WorkOrderStatus::Received],
            WorkOrderStatus::InDiagnosis,
            $actor,
            changes: fn (WorkOrder $locked) => $locked->technician_id === null && $actor->is_technician
                ? ['technician_id' => $actor->id]
                : [],
        );
    }
}
