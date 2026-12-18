<?php

namespace App\Actions\WorkOrders;

use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assigns or reassigns the technician (null = no technician) of an open work
 * order. Only assignable technicians (active and marked as technician).
 */
class AssignWorkOrder
{
    public function handle(User $actor, WorkOrder $order, ?int $technicianId): WorkOrder
    {
        return DB::transaction(function () use ($order, $technicianId) {
            $locked = WorkOrderTransition::lock($order);

            if ($technicianId !== null && ! User::query()->assignableTechnicians()->whereKey($technicianId)->exists()) {
                throw ValidationException::withMessages(['technician_id' => __('work_orders.validation.technician_not_assignable')]);
            }

            $locked->technician_id = $technicianId;
            $locked->save();

            return $locked;
        });
    }
}
