<?php

namespace App\Actions\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;

/**
 * Saves the diagnosis (text for the client) and the estimated delivery date
 * while the work order is in in_diagnosis, in_repair or waiting_parts. In
 * awaiting_approval it is not editable: the quote already went out with it.
 */
class SaveDiagnosis
{
    public function handle(User $actor, WorkOrder $order, string $diagnosis, string $estimatedDeliveryOn): WorkOrder
    {
        return DB::transaction(function () use ($actor, $order, $diagnosis, $estimatedDeliveryOn) {
            $locked = WorkOrderTransition::lock($order, [WorkOrderStatus::InDiagnosis, WorkOrderStatus::InRepair, WorkOrderStatus::WaitingParts]);

            $locked->forceFill([
                'diagnosis' => trim($diagnosis),
                'estimated_delivery_on' => $estimatedDeliveryOn,
                'diagnosed_at' => now(),
                'diagnosed_by' => $actor->id,
            ])->save();

            return $locked;
        });
    }
}
