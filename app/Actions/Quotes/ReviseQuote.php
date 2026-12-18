<?php

namespace App\Actions\Quotes;

use App\Actions\WorkOrders\WorkOrderTransition;
use App\Enums\ActivityEvent;
use App\Enums\QuoteStatus;
use App\Enums\WorkOrderStatus;
use App\Exceptions\StaleWorkOrderException;
use App\Models\Quote;
use App\Models\QuoteLine;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * New draft (revision + 1, same number) from the pending quote of a work order
 * in awaiting_approval, or from the last rejected initial quote of a work order
 * ready for pickup because of it (docs/modulos/presupuestos.md 5.2). It copies
 * lines, VAT and the note. The previous quote changes when this one is sent.
 */
class ReviseQuote
{
    public function handle(User $actor, WorkOrder $order, Quote $from): Quote
    {
        return DB::transaction(function () use ($actor, $order, $from) {
            $locked = WorkOrderTransition::lock($order, [WorkOrderStatus::AwaitingApproval, WorkOrderStatus::ReadyForPickup]);

            $source = Quote::query()->lockForUpdate()->find($from->id);

            if ($source === null || $source->work_order_id !== $locked->id || $locked->revisableQuote()?->id !== $source->id) {
                throw new StaleWorkOrderException;
            }

            if ($locked->quotes()->where('status', QuoteStatus::Draft->value)->exists()) {
                throw ValidationException::withMessages(['quote' => __('quotes.errors.draft_exists')]);
            }

            $draft = new Quote;
            $draft->forceFill([
                'work_order_id' => $locked->id,
                'number' => $source->number,
                'revision' => $source->revision + 1,
                'previous_quote_id' => $source->id,
                'kind' => $source->kind,
                'status' => QuoteStatus::Draft,
                'vat_mode' => $source->vat_mode,
                'vat_rate' => $source->vat_rate,
                'deduction_amount' => $source->deduction_amount,
                'notes_for_client' => $source->notes_for_client,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            $source->lines()->get()->each(fn (QuoteLine $line) => $draft->lines()->forceCreate([
                'kind' => $line->kind,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price' => $line->unit_price,
                'sort_order' => $line->sort_order,
                'line_total' => $line->line_total,
            ]));

            app(ApplyQuoteTotals::class)->handle($draft, (string) $draft->deduction_amount);

            QuoteLog::record(ActivityEvent::QuoteCreated, $draft, $actor);

            return $draft->refresh();
        });
    }
}
