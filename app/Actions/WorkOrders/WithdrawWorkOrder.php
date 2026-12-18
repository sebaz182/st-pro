<?php

namespace App\Actions\WorkOrders;

use App\Actions\Quotes\DiscardQuoteDraft;
use App\Actions\Quotes\RejectQuote;
use App\Actions\Quotes\SyncWorkOrderWithQuote;
use App\Enums\WorkOrderOutcome;
use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The client takes the device back without repair: received, in_diagnosis or
 * awaiting_approval -> ready_for_pickup with outcome "withdrawn". The reason is optional.
 *
 * The pending quote is rejected ("Retiro sin reparar") and the open draft is
 * deleted, in the same transaction. If the work order already has an accepted
 * quote (it waits for an extension) the withdrawal is refused: the extension
 * is rejected first and the work order is marked ready.
 */
class WithdrawWorkOrder
{
    public function __construct(
        private readonly WorkOrderTransition $transition,
        private readonly RejectQuote $rejectQuote,
        private readonly DiscardQuoteDraft $discardDraft,
    ) {}

    public function handle(User $actor, WorkOrder $order, ?string $reason = null): WorkOrder
    {
        $reason = $reason === null || trim($reason) === '' ? null : trim($reason);

        return DB::transaction(function () use ($actor, $order, $reason) {
            $locked = $this->transition->handle(
                $order,
                [WorkOrderStatus::Received, WorkOrderStatus::InDiagnosis, WorkOrderStatus::AwaitingApproval],
                WorkOrderStatus::ReadyForPickup,
                $actor,
                changes: ['ready_at' => now()],
                outcome: WorkOrderOutcome::Withdrawn,
                reason: $reason,
                guard: function (WorkOrder $current) {
                    if ($current->status === WorkOrderStatus::AwaitingApproval && SyncWorkOrderWithQuote::hasAcceptedQuote($current)) {
                        throw ValidationException::withMessages(['work_order' => __('quotes.errors.accepted_exists')]);
                    }
                },
            );

            $this->rejectQuote->forWithdrawal($locked, $actor, $reason);
            $this->discardDraft->forOrder($locked, $actor);

            return $locked;
        });
    }
}
