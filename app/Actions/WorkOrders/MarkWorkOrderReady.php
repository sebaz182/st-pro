<?php

namespace App\Actions\WorkOrders;

use App\Actions\Quotes\DiscardQuoteDraft;
use App\Enums\WorkOrderOutcome;
use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marks the work order ready for pickup.
 *
 * - From in_diagnosis: outcome not_repairable or no_fault_found, with the diagnosis loaded.
 * - From in_repair or waiting_parts: outcome repaired or not_repairable, and
 *   work_performed (the work done, or the reason if it could not be repaired).
 *
 * The open quote draft, if any, is deleted in the same transaction.
 */
class MarkWorkOrderReady
{
    public function __construct(
        private readonly WorkOrderTransition $transition,
        private readonly DiscardQuoteDraft $discardDraft,
    ) {}

    public function handle(User $actor, WorkOrder $order, WorkOrderOutcome $outcome, ?string $workPerformed = null): WorkOrder
    {
        $workPerformed = $workPerformed === null || trim($workPerformed) === '' ? null : trim($workPerformed);

        return DB::transaction(function () use ($actor, $order, $outcome, $workPerformed) {
            $locked = $this->transition->handle(
                $order,
                [WorkOrderStatus::InDiagnosis, WorkOrderStatus::InRepair, WorkOrderStatus::WaitingParts],
                WorkOrderStatus::ReadyForPickup,
                $actor,
                changes: fn (WorkOrder $locked) => [
                    'ready_at' => now(),
                    'work_performed' => $workPerformed ?? $locked->work_performed,
                ],
                outcome: $outcome,
                guard: function (WorkOrder $locked) use ($outcome, $workPerformed) {
                    if ($locked->status === WorkOrderStatus::InDiagnosis) {
                        if (! in_array($outcome, [WorkOrderOutcome::NotRepairable, WorkOrderOutcome::NoFaultFound], true)) {
                            throw ValidationException::withMessages(['outcome' => __('work_orders.validation.outcome_invalid')]);
                        }

                        if (blank($locked->diagnosis)) {
                            throw ValidationException::withMessages(['outcome' => __('work_orders.validation.diagnosis_required')]);
                        }

                        return;
                    }

                    if (! in_array($outcome, [WorkOrderOutcome::Repaired, WorkOrderOutcome::NotRepairable], true)) {
                        throw ValidationException::withMessages(['outcome' => __('work_orders.validation.outcome_invalid')]);
                    }

                    if ($workPerformed === null && blank($locked->work_performed)) {
                        throw ValidationException::withMessages(['work_performed' => __('work_orders.validation.work_performed_required')]);
                    }
                },
            );

            $this->discardDraft->forOrder($locked, $actor);

            return $locked;
        });
    }
}
