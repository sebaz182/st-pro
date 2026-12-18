<?php

namespace App\Actions\Quotes;

use App\Actions\WorkOrders\WorkOrderTransition;
use App\Enums\ActivityEvent;
use App\Enums\QuoteDecisionChannel;
use App\Enums\QuoteKind;
use App\Enums\QuoteStatus;
use App\Enums\WorkOrderStatus;
use App\Events\QuoteDecided;
use App\Exceptions\StaleWorkOrderException;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Registers the rejection of the pending quote, by the staff or by the client
 * from the link (docs/modulos/presupuestos.md 5.3 and 6.2). The client can only
 * reject a quote that is still valid. An initial quote leaves the work order
 * ready for pickup with outcome quote_rejected (its draft revision, if any,
 * stays: "the client changed his mind"); an extension sends it back to in_repair
 * (and its draft revision goes away).
 */
class RejectQuote
{
    public function __construct(
        private readonly SyncWorkOrderWithQuote $sync,
        private readonly DiscardQuoteDraft $discard,
    ) {}

    public function handle(
        ?User $actor,
        WorkOrder $order,
        Quote $quote,
        QuoteDecisionChannel $channel,
        ?string $reason = null,
        ?string $ip = null,
    ): Quote {
        if (($actor === null) !== ($channel === QuoteDecisionChannel::PublicLink)) {
            throw new LogicException('Solo la decisión por el link público va sin usuario.');
        }

        $rejected = DB::transaction(function () use ($actor, $order, $quote, $channel, $reason, $ip) {
            $locked = WorkOrderTransition::lock($order, [WorkOrderStatus::AwaitingApproval]);
            $pending = SyncWorkOrderWithQuote::lockPending($locked, $quote);

            if ($channel === QuoteDecisionChannel::PublicLink && $pending->isEffectivelyExpired()) {
                throw new StaleWorkOrderException;
            }

            $this->markRejected($pending, $actor, $channel, $reason, $ip);

            $this->sync->afterReject($locked, $pending, $actor);

            if ($pending->kind === QuoteKind::Extension) {
                $this->discard->forOrder($locked, $actor);
            }

            return $pending->refresh();
        });

        QuoteDecided::dispatch($rejected);

        return $rejected;
    }

    /**
     * The pending quote of a work order that is withdrawn without repair: rejected
     * at the counter by whoever registers the withdrawal. Call it inside the
     * transaction of WithdrawWorkOrder, with the work order locked.
     */
    public function forWithdrawal(WorkOrder $locked, User $actor, ?string $reason): void
    {
        $pending = Quote::query()->where('work_order_id', $locked->id)
            ->whereIn('status', QuoteStatus::valuesOf(QuoteStatus::pending()))
            ->lockForUpdate()->first();

        if ($pending === null) {
            return;
        }

        $text = __('quotes.reasons.withdrawn').($reason === null ? '' : ': '.$reason);
        $this->markRejected($pending, $actor, QuoteDecisionChannel::Counter, $text, null);
    }

    private function markRejected(Quote $pending, ?User $actor, QuoteDecisionChannel $channel, ?string $reason, ?string $ip): void
    {
        $reason = $reason === null || trim($reason) === '' ? null : mb_substr(trim($reason), 0, 500);

        $pending->forceFill([
            'status' => QuoteStatus::Rejected,
            'decided_at' => now(),
            'decided_by' => $actor?->id,
            'decision_channel' => $channel,
            'decision_ip' => $channel === QuoteDecisionChannel::PublicLink ? $ip : null,
            'rejection_reason' => $reason,
            'updated_by' => $actor?->id,
        ])->save();

        QuoteLog::record(
            ActivityEvent::QuoteRejected,
            $pending,
            $actor,
            array_filter(['channel' => $channel->value, 'reason' => $reason], fn ($v) => $v !== null),
            $channel === QuoteDecisionChannel::PublicLink ? $ip : null,
        );
    }
}
