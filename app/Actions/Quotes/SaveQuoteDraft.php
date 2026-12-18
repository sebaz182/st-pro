<?php

namespace App\Actions\Quotes;

use App\Actions\WorkOrders\WorkOrderTransition;
use App\Enums\QuoteStatus;
use App\Enums\VatMode;
use App\Exceptions\StaleWorkOrderException;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;

/**
 * Saves a draft: replaces its lines (delete and insert), the VAT mode and rate
 * and the note, and recalculates the amounts in the server. A quote that is
 * not a draft anymore (or whose work order moved) answers 409. Saving does not
 * write to the activity log.
 */
class SaveQuoteDraft
{
    public function __construct(private readonly ApplyQuoteTotals $totals) {}

    /**
     * @param  array{lines: list<array{kind: string, description: string, quantity: string, unit_price: string}>, vat_mode: string, vat_rate?: string|null, notes_for_client?: string|null}  $data
     */
    public function handle(User $actor, WorkOrder $order, Quote $quote, array $data): Quote
    {
        return DB::transaction(function () use ($actor, $order, $quote, $data) {
            $locked = WorkOrderTransition::lock($order, $quote->draftOrderStates());
            $draft = Quote::query()->lockForUpdate()->find($quote->id);

            if ($draft === null || $draft->work_order_id !== $locked->id || $draft->status !== QuoteStatus::Draft) {
                throw new StaleWorkOrderException;
            }

            $mode = VatMode::from($data['vat_mode']);
            $notes = isset($data['notes_for_client']) ? trim($data['notes_for_client']) : '';

            $draft->lines()->delete();

            foreach (array_values($data['lines']) as $i => $line) {
                $draft->lines()->forceCreate([
                    'quote_id' => $draft->id,
                    'kind' => $line['kind'],
                    'description' => trim($line['description']),
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'line_total' => '0.00',
                    'sort_order' => $i + 1,
                ]);
            }

            $draft->forceFill([
                'vat_mode' => $mode,
                'vat_rate' => $mode === VatMode::Itemized ? number_format((float) ($data['vat_rate'] ?? 0), 2, '.', '') : null,
                'notes_for_client' => $notes === '' ? null : $notes,
                'updated_by' => $actor->id,
            ]);

            return $this->totals->handle($draft, (string) $draft->deduction_amount)->refresh();
        });
    }
}
