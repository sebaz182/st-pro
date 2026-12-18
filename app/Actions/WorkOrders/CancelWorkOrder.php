<?php

namespace App\Actions\WorkOrders;

use App\Actions\Quotes\DiscardQuoteDraft;
use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * received or in_diagnosis -> cancelled. Mandatory reason; the device
 * password is erased. (Step 6 adds "no active payments".) A cancelled work
 * order keeps its number. The open quote draft, if any, is deleted.
 */
class CancelWorkOrder
{
    public function __construct(
        private readonly WorkOrderTransition $transition,
        private readonly DiscardQuoteDraft $discardDraft,
    ) {}

    public function handle(User $actor, WorkOrder $order, string $reason): WorkOrder
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('work_orders.validation.reason_required')]);
        }

        return DB::transaction(function () use ($actor, $order, $reason) {
            $locked = $this->transition->handle(
                $order,
                [WorkOrderStatus::Received, WorkOrderStatus::InDiagnosis],
                WorkOrderStatus::Cancelled,
                $actor,
                changes: [
                    'cancelled_at' => now(),
                    'cancelled_by' => $actor->id,
                    'cancel_reason' => $reason,
                    'device_password' => null,
                    'device_password_erased_at' => now(),
                ],
                reason: $reason,
            );

            $this->discardDraft->forOrder($locked, $actor);

            return $locked;
        });
    }
}
