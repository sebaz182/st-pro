<?php

namespace App\Actions\Quotes;

use App\Actions\WorkOrders\WorkOrderTransition;
use App\Enums\QuoteKind;
use App\Enums\QuoteStatus;
use App\Enums\WorkOrderOutcome;
use App\Enums\WorkOrderStatus;
use App\Exceptions\StaleWorkOrderException;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;

/**
 * Moves of the work order that follow a quote (docs/modulos/presupuestos.md
 * 5.3), all through WorkOrderTransition. Internal piece of SendQuote,
 * AcceptQuote and RejectQuote: they call it inside their transaction, with the
 * work order already locked (always the work order first, then the quote).
 */
class SyncWorkOrderWithQuote
{
    public function __construct(private readonly WorkOrderTransition $transition) {}

    /**
     * Locked fresh copy of the quote of this work order that must be pending
     * (sent or expired); anything else is a stale screen. Call it after locking the work order.
     */
    public static function lockPending(WorkOrder $order, Quote $quote): Quote
    {
        $locked = Quote::query()->lockForUpdate()->find($quote->id);

        if ($locked === null || $locked->work_order_id !== $order->id || ! $locked->isPending()) {
            throw new StaleWorkOrderException;
        }

        return $locked;
    }

    /**
     * The work order goes to awaiting_approval (a revision of the pending one
     * leaves it where it is).
     */
    public function afterSend(WorkOrder $locked, Quote $quote, ?User $actor): void
    {
        $reason = __('quotes.reasons.sent', ['code' => $quote->code]);

        if ($quote->previous_quote_id === null) {
            $from = $quote->kind === QuoteKind::Extension ? WorkOrderStatus::InRepair : WorkOrderStatus::InDiagnosis;
            $this->transition->handle($locked, [$from], WorkOrderStatus::AwaitingApproval, $actor, reason: $reason);

            return;
        }

        if ($locked->status === WorkOrderStatus::AwaitingApproval) {
            return;
        }

        // Revision of a rejected quote: the work order was ready for pickup because of it.
        $this->transition->handle(
            $locked,
            [WorkOrderStatus::ReadyForPickup],
            WorkOrderStatus::AwaitingApproval,
            $actor,
            changes: ['ready_at' => null],
            reason: $reason,
            guard: function (WorkOrder $order) {
                if ($order->outcome !== WorkOrderOutcome::QuoteRejected) {
                    throw new StaleWorkOrderException;
                }
            },
        );
    }

    public function afterAccept(WorkOrder $locked, Quote $quote, ?User $actor): void
    {
        $this->transition->handle(
            $locked,
            [WorkOrderStatus::AwaitingApproval],
            WorkOrderStatus::InRepair,
            $actor,
            reason: __('quotes.reasons.accepted', ['code' => $quote->code]),
        );
    }

    public function afterReject(WorkOrder $locked, Quote $quote, ?User $actor): void
    {
        $reason = __('quotes.reasons.rejected', ['code' => $quote->code]);

        if ($quote->kind === QuoteKind::Extension) {
            $this->transition->handle($locked, [WorkOrderStatus::AwaitingApproval], WorkOrderStatus::InRepair, $actor, reason: $reason);

            return;
        }

        $this->transition->handle(
            $locked,
            [WorkOrderStatus::AwaitingApproval],
            WorkOrderStatus::ReadyForPickup,
            $actor,
            changes: ['ready_at' => now()],
            outcome: WorkOrderOutcome::QuoteRejected,
            reason: $reason,
        );
    }

    /**
     * True if the work order has an accepted quote (it is waiting for an extension).
     */
    public static function hasAcceptedQuote(WorkOrder $order): bool
    {
        return $order->quotes()->where('status', QuoteStatus::Accepted->value)->exists();
    }
}
