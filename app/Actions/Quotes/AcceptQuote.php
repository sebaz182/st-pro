<?php

namespace App\Actions\Quotes;

use App\Actions\WorkOrders\WorkOrderTransition;
use App\Enums\ActivityEvent;
use App\Enums\QuoteDecisionChannel;
use App\Enums\QuoteStatus;
use App\Enums\WorkOrderStatus;
use App\Events\QuoteDecided;
use App\Exceptions\StaleWorkOrderException;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Registers the acceptance of the pending quote (docs/modulos/presupuestos.md
 * 5.1, 5.3 and 6.2): by the staff (any channel but the public link) or by the
 * client from the link (no actor, channel public_link, with the IP). An
 * expired quote (flagged or past its date) needs a staff member and
 * $acceptLate; the client can never accept it. Locks the work order, then the
 * quote. The work order goes to in_repair.
 */
class AcceptQuote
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
        ?string $ip = null,
        bool $acceptLate = false,
    ): Quote {
        if (($actor === null) !== ($channel === QuoteDecisionChannel::PublicLink)) {
            throw new LogicException('Solo la decisión por el link público va sin usuario.');
        }

        $accepted = DB::transaction(function () use ($actor, $order, $quote, $channel, $ip, $acceptLate) {
            $locked = WorkOrderTransition::lock($order, [WorkOrderStatus::AwaitingApproval]);
            $pending = SyncWorkOrderWithQuote::lockPending($locked, $quote);
            $late = $pending->isEffectivelyExpired();

            if ($late) {
                if ($channel === QuoteDecisionChannel::PublicLink) {
                    throw new StaleWorkOrderException;
                }

                if (! $acceptLate) {
                    throw ValidationException::withMessages(['accept_late' => __('quotes.errors.expired')]);
                }
            }

            $pending->forceFill([
                'status' => QuoteStatus::Accepted,
                'decided_at' => now(),
                'decided_by' => $actor?->id,
                'decision_channel' => $channel,
                'decision_ip' => $channel === QuoteDecisionChannel::PublicLink ? $ip : null,
                'accepted_late' => $late,
                'updated_by' => $actor?->id,
            ])->save();

            $this->sync->afterAccept($locked, $pending, $actor);
            // A revision still in preparation of what was just accepted makes no sense anymore.
            $this->discard->forOrder($locked, $actor);

            QuoteLog::record(
                $late ? ActivityEvent::QuoteAcceptedLate : ActivityEvent::QuoteAccepted,
                $pending,
                $actor,
                ['channel' => $channel->value],
                $channel === QuoteDecisionChannel::PublicLink ? $ip : null,
            );

            return $pending->refresh();
        });

        QuoteDecided::dispatch($accepted);

        return $accepted;
    }
}
