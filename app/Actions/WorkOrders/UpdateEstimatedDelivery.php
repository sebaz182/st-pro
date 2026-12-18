<?php

namespace App\Actions\WorkOrders;

use App\Enums\ActivityEvent;
use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\SecurityActivity;
use Illuminate\Support\Facades\DB;

/**
 * Changes the estimated delivery date of an open work order that is not ready
 * yet. Each change is an "estimated_delivery_changed" event of the workshop
 * log with the previous and the new date.
 */
class UpdateEstimatedDelivery
{
    public function handle(User $actor, WorkOrder $order, string $date): WorkOrder
    {
        return DB::transaction(function () use ($actor, $order, $date) {
            $locked = WorkOrderTransition::lock($order, WorkOrderStatus::overdueCandidates());
            $old = $locked->estimated_delivery_on?->toDateString();

            if ($old === $date) {
                return $locked;
            }

            // The explicit event below replaces the generic "updated" entry.
            $locked->disableLogging();
            $locked->estimated_delivery_on = $date;
            $locked->save();
            $locked->enableLogging();

            SecurityActivity::log(ActivityEvent::EstimatedDeliveryChanged, $locked, [
                'old' => ['estimated_delivery_on' => $old],
                'attributes' => ['estimated_delivery_on' => $date],
            ], $actor);

            return $locked;
        });
    }
}
