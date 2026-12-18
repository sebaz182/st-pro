<?php

namespace App\Actions\Quotes;

use App\Actions\Documents\StoreDocument;
use App\Actions\Support\NextSequenceValue;
use App\Actions\WorkOrders\WorkOrderTransition;
use App\Enums\ActivityEvent;
use App\Enums\QuoteKind;
use App\Enums\QuoteStatus;
use App\Enums\WorkOrderStatus;
use App\Events\QuoteSent;
use App\Exceptions\StaleWorkOrderException;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\AppSettings;
use App\Support\BusinessClock;
use App\Support\SecurityActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Issues a draft (docs/modulos/presupuestos.md 5.3 and 8.1): recalculates,
 * numbers it (only revision 1; revisions keep the number), sets the validity,
 * freezes it as "sent", supersedes the previous revision and moves the work
 * order. Everything in one transaction: if anything fails nothing is left, the
 * number included. It also freezes the snapshot and generates the PDF (stored
 * once, immutable, with its SHA-256): if the PDF fails nothing is left.
 */
class SendQuote
{
    public function __construct(
        private readonly NextSequenceValue $sequence,
        private readonly ApplyQuoteTotals $totals,
        private readonly SyncWorkOrderWithQuote $sync,
        private readonly BuildQuoteSnapshot $buildSnapshot,
        private readonly GenerateQuoteDocument $generateDocument,
    ) {}

    /**
     * @param  string|null  $validUntil  Y-m-d; default today plus the configured validity
     * @param  string|null  $estimatedDeliveryOn  Y-m-d; default the one of the work order
     */
    public function handle(User $actor, WorkOrder $order, Quote $quote, ?string $validUntil = null, ?string $estimatedDeliveryOn = null): Quote
    {
        $document = null;

        try {
            $sent = DB::transaction(function () use ($actor, $order, $quote, $validUntil, $estimatedDeliveryOn, &$document) {
                $locked = WorkOrderTransition::lock($order, $quote->draftOrderStates());
                $draft = Quote::query()->lockForUpdate()->find($quote->id);

                if ($draft === null || $draft->work_order_id !== $locked->id || $draft->status !== QuoteStatus::Draft) {
                    throw new StaleWorkOrderException;
                }

                $previous = $draft->previous_quote_id === null ? null : Quote::query()->lockForUpdate()->find($draft->previous_quote_id);

                if ($previous !== null && $locked->status === WorkOrderStatus::AwaitingApproval && ! $previous->isPending()) {
                    throw new StaleWorkOrderException;
                }

                if (! $draft->lines()->exists()) {
                    throw ValidationException::withMessages(['lines' => __('quotes.validation.lines_required')]);
                }

                if ($draft->kind === QuoteKind::Initial && blank($locked->diagnosis)) {
                    throw ValidationException::withMessages(['diagnosis' => __('quotes.validation.diagnosis_required')]);
                }

                $today = BusinessClock::today();
                $delivery = $estimatedDeliveryOn ?? $locked->estimated_delivery_on?->toDateString();

                if ($delivery === null || $delivery < $today->toDateString()) {
                    throw ValidationException::withMessages(['estimated_delivery_on' => __('quotes.validation.estimated_delivery_required')]);
                }

                $validity = $validUntil ?? $today->addDays(max(1, (int) AppSettings::instance()->get('workshop.quote_validity_days', 15)))->toDateString();

                if ($validity < $today->toDateString() || $validity > $today->addDays(90)->toDateString()) {
                    throw ValidationException::withMessages(['valid_until' => __('quotes.validation.valid_until_range')]);
                }

                $this->updateDelivery($locked, $delivery, $actor);

                // The deduction is read again from the work order (its fee does not change after intake).
                $deduction = $draft->kind === QuoteKind::Initial && (float) $draft->deduction_amount > 0
                    ? number_format((float) $locked->diagnosis_fee, 2, '.', '')
                    : '0.00';
                $this->totals->handle($draft, $deduction);

                $draft->forceFill([
                    'number' => $draft->number ?? $this->sequence->handle('quotes'),
                    'status' => QuoteStatus::Sent,
                    'valid_until' => $validity,
                    'estimated_delivery_on' => $delivery,
                    'sent_at' => now(),
                    'sent_by' => $actor->id,
                    'updated_by' => $actor->id,
                ])->save();

                if ($previous !== null && $previous->isPending()) {
                    $previous->forceFill(['status' => QuoteStatus::Superseded, 'updated_by' => $actor->id])->save();
                    QuoteLog::record(ActivityEvent::QuoteSuperseded, $previous, $actor, ['superseded_by' => $draft->code]);
                }

                $this->sync->afterSend($locked, $draft, $actor);

                QuoteLog::record(ActivityEvent::QuoteSent, $draft, $actor, ['valid_until' => $validity]);

                // Frozen here: the single source of the PDF and of the public link.
                $draft->refresh();
                $snapshot = $this->buildSnapshot->handle($draft);
                $draft->forceFill(['snapshot' => $snapshot])->save();
                $document = $this->generateDocument->handle($actor, $draft, $snapshot);

                return $draft->refresh();

            });
        } catch (Throwable $e) {
            // The transaction went back: the file written for the PDF would stay orphaned.
            if ($document !== null) {
                Storage::disk(StoreDocument::DISK)->delete($document->path);
            }

            throw $e;
        }

        QuoteSent::dispatch($sent);

        return $sent;
    }

    /**
     * The sending dialog can correct the estimated date: the change goes to the
     * log like any other (the explicit event replaces the generic "updated").
     */
    private function updateDelivery(WorkOrder $locked, string $date, User $actor): void
    {
        $old = $locked->estimated_delivery_on?->toDateString();

        if ($old === $date) {
            return;
        }

        $locked->disableLogging();
        $locked->estimated_delivery_on = $date;
        $locked->save();
        $locked->enableLogging();

        SecurityActivity::log(ActivityEvent::EstimatedDeliveryChanged, $locked, [
            'old' => ['estimated_delivery_on' => $old],
            'attributes' => ['estimated_delivery_on' => $date],
        ], $actor);
    }
}
