<?php

namespace App\Actions\Quotes;

use App\Actions\WorkOrders\WorkOrderTransition;
use App\Enums\ActivityEvent;
use App\Enums\QuoteStatus;
use App\Exceptions\StaleWorkOrderException;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a draft (its lines go in cascade) and leaves a "quote_discarded"
 * entry in the log. A draft never took a number, so no gaps are left.
 */
class DiscardQuoteDraft
{
    public function handle(User $actor, WorkOrder $order, Quote $quote): void
    {
        DB::transaction(function () use ($actor, $order, $quote) {
            $locked = WorkOrderTransition::lock($order);
            $draft = Quote::query()->lockForUpdate()->find($quote->id);

            if ($draft === null || $draft->work_order_id !== $locked->id || $draft->status !== QuoteStatus::Draft) {
                throw new StaleWorkOrderException;
            }

            $this->discard($draft, $actor);
        });
    }

    /**
     * Deletes the open draft of a work order, if any. Call it inside the
     * transaction of the action that closes or moves the (already locked) work order.
     */
    public function forOrder(WorkOrder $locked, ?User $actor): void
    {
        $draft = Quote::query()->where('work_order_id', $locked->id)
            ->where('status', QuoteStatus::Draft->value)->lockForUpdate()->first();

        if ($draft !== null) {
            $this->discard($draft, $actor);
        }
    }

    private function discard(Quote $draft, ?User $actor): void
    {
        QuoteLog::record(ActivityEvent::QuoteDiscarded, $draft, $actor);
        $draft->delete();
    }
}
