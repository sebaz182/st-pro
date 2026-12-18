<?php

namespace App\Actions\Quotes;

use App\Actions\WorkOrders\WorkOrderTransition;
use App\Enums\ActivityEvent;
use App\Enums\QuoteKind;
use App\Enums\QuoteStatus;
use App\Enums\VatMode;
use App\Enums\WorkOrderStatus;
use App\Exceptions\StaleWorkOrderException;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\AppSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates the draft of a quote (docs/modulos/presupuestos.md 5.2): an initial
 * quote in in_diagnosis or an extension in in_repair. VAT and the diagnosis
 * deduction are copied from the configuration now and stay as they are even if
 * the configuration changes later. Revisions are made by ReviseQuote.
 */
class CreateQuote
{
    public function handle(User $actor, WorkOrder $order): Quote
    {
        return DB::transaction(function () use ($actor, $order) {
            $locked = WorkOrderTransition::lock($order, [WorkOrderStatus::InDiagnosis, WorkOrderStatus::InRepair]);

            if ($locked->quotes()->where('status', QuoteStatus::Draft->value)->exists()) {
                throw ValidationException::withMessages(['quote' => __('quotes.errors.draft_exists')]);
            }

            $kind = $locked->status === WorkOrderStatus::InRepair ? QuoteKind::Extension : QuoteKind::Initial;

            // An initial quote exists only before any other one went out.
            if ($kind === QuoteKind::Initial && $locked->quotes()->exists()) {
                throw new StaleWorkOrderException;
            }

            $settings = AppSettings::instance();
            $mode = VatMode::tryFrom((string) $settings->get('workshop.vat_mode', 'included')) ?? VatMode::Included;
            $deduct = $kind === QuoteKind::Initial && $settings->bool('workshop.diagnosis_fee_deductible', true);

            $quote = new Quote;
            $quote->forceFill([
                'work_order_id' => $locked->id,
                'revision' => 1,
                'kind' => $kind,
                'status' => QuoteStatus::Draft,
                'vat_mode' => $mode,
                'vat_rate' => $mode === VatMode::Itemized ? number_format((float) $settings->get('workshop.vat_rate', 21), 2, '.', '') : null,
                'deduction_amount' => $deduct ? number_format((float) $locked->diagnosis_fee, 2, '.', '') : '0.00',
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            QuoteLog::record(ActivityEvent::QuoteCreated, $quote, $actor);

            return $quote->refresh();
        });
    }
}
