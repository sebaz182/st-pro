<?php

namespace App\Actions\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;

/**
 * waiting_parts -> in_repair.
 */
class ResumeWorkOrder
{
    public function __construct(private readonly WorkOrderTransition $transition) {}

    public function handle(User $actor, WorkOrder $order): WorkOrder
    {
        return $this->transition->handle($order, [WorkOrderStatus::WaitingParts], WorkOrderStatus::InRepair, $actor);
    }
}
