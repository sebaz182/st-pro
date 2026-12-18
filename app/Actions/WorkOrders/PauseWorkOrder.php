<?php

namespace App\Actions\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Validation\ValidationException;

/**
 * in_repair -> waiting_parts. The reason is mandatory and stays in the timeline.
 */
class PauseWorkOrder
{
    public function __construct(private readonly WorkOrderTransition $transition) {}

    public function handle(User $actor, WorkOrder $order, string $reason): WorkOrder
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('work_orders.validation.reason_required')]);
        }

        return $this->transition->handle($order, [WorkOrderStatus::InRepair], WorkOrderStatus::WaitingParts, $actor, reason: $reason);
    }
}
