<?php

namespace App\Http\Concerns;

use App\Enums\WorkOrderStatus;
use App\Models\Quote;
use App\Models\QuoteLine;
use App\Models\User;
use App\Models\WorkOrder;

/**
 * Quote data for the screens: only what they need (never the snapshot nor the
 * IP of a public decision) and what the user can do now (permission AND state;
 * the actions check both again). Amounts go as decimal strings.
 */
trait PresentsQuotes
{
    /**
     * @return array<string, mixed>
     */
    protected function presentQuote(Quote $quote, WorkOrder $order, User $actor, bool $withLines = false): array
    {
        $expired = $quote->isEffectivelyExpired();
        $open = $order->canBeEdited();
        $awaiting = $order->status === WorkOrderStatus::AwaitingApproval;
        $canDecide = $open && $awaiting && $quote->isPending() && $actor->can('decide', $quote);
        $canQuote = $open && $actor->can('update', $quote);

        $data = [
            'id' => $quote->id,
            'code' => $quote->code,
            'number' => $quote->number,
            'revision' => $quote->revision,
            'kind' => $quote->kind->value,
            'kind_label' => $quote->kind->label(),
            'status' => $quote->status->value,
            'status_label' => $quote->status->label(),
            'expired' => $expired,
            'vat_mode' => $quote->vat_mode->value,
            'vat_rate' => $quote->vat_rate,
            'subtotal' => $quote->subtotal,
            'vat_amount' => $quote->vat_amount,
            'total' => $quote->total,
            'deduction_amount' => $quote->deduction_amount,
            'amount_due' => $quote->amount_due,
            'valid_until' => $quote->valid_until?->toDateString(),
            'estimated_delivery_on' => $quote->estimated_delivery_on?->toDateString(),
            'notes_for_client' => $quote->notes_for_client,
            'sent_at' => $quote->sent_at?->toIso8601String(),
            'sent_by' => $quote->sentBy?->name,
            'decided_at' => $quote->decided_at?->toIso8601String(),
            'decided_by' => $quote->decidedBy?->name,
            'decision_channel' => $quote->decision_channel?->value,
            'decision_channel_label' => $quote->decision_channel?->label(),
            'accepted_late' => $quote->accepted_late,
            'rejection_reason' => $quote->rejection_reason,
            'urls' => [
                'show' => route('work-orders.quotes.show', [$order, $quote]),
                'edit' => $quote->isDraft() && $canQuote ? route('work-orders.quotes.edit', [$order, $quote]) : null,
                // Draft: PDF on the fly marked "BORRADOR". Sent and later: the stored, immutable PDF.
                'preview' => $quote->isDraft() && $canQuote ? route('work-orders.quotes.preview', [$order, $quote]) : null,
                'pdf' => $quote->isDraft() ? null : route('work-orders.quotes.pdf', [$order, $quote]),
                'pdf_download' => $quote->isDraft() ? null : route('work-orders.quotes.pdf', [$order, $quote, 'download' => 1]),
            ],
            'can' => [
                'edit' => $canQuote && $quote->isDraft() && in_array($order->status, $quote->draftOrderStates(), true),
                'accept' => $canDecide,
                'reject' => $canDecide,
                'revise' => $canQuote && $order->revisableQuote()?->id === $quote->id && ! $order->draftQuote,
            ],
        ];

        if ($withLines) {
            $data['lines'] = $quote->lines->map(fn (QuoteLine $line) => [
                'id' => $line->id,
                'kind' => $line->kind->value,
                'kind_label' => $line->kind->label(),
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price' => $line->unit_price,
                'line_total' => $line->line_total,
            ])->all();
        }

        return $data;
    }
}
