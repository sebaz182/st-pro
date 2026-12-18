<?php

namespace Database\Factories;

use App\Enums\QuoteDecisionChannel;
use App\Enums\QuoteKind;
use App\Enums\QuoteLineKind;
use App\Enums\QuoteStatus;
use App\Enums\VatMode;
use App\Models\Quote;
use App\Models\QuoteLine;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Quotes in any state. Like WorkOrderFactory it only writes rows: it does not
 * number through NextSequenceValue, does not touch the work order nor write the
 * log, so tests that need the real flow use the actions. Without lines the
 * amounts are 0; withLines() adds lines and keeps the amounts consistent with
 * the VAT mode (included: total = subtotal; itemized: IVA once over the subtotal).
 *
 * @extends Factory<Quote>
 */
class QuoteFactory extends Factory
{
    private static int $number = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'work_order_id' => WorkOrder::factory()->awaitingApproval(),
            'number' => null,
            'revision' => 1,
            'previous_quote_id' => null,
            'kind' => QuoteKind::Initial,
            'status' => QuoteStatus::Draft,
            'vat_mode' => VatMode::Included,
            'vat_rate' => null,
            'subtotal' => '0.00',
            'vat_amount' => '0.00',
            'total' => '0.00',
            'deduction_amount' => '0.00',
            'amount_due' => '0.00',
            'valid_until' => null,
            'estimated_delivery_on' => null,
            'notes_for_client' => null,
            'snapshot' => null,
        ];
    }

    public function forWorkOrder(WorkOrder $order): static
    {
        return $this->state(fn () => ['work_order_id' => $order->id]);
    }

    // ---------------------------------------------------------------------
    // Kind and VAT mode
    // ---------------------------------------------------------------------

    public function initial(): static
    {
        return $this->state(fn () => ['kind' => QuoteKind::Initial]);
    }

    public function extension(): static
    {
        return $this->state(fn () => ['kind' => QuoteKind::Extension, 'deduction_amount' => '0.00']);
    }

    /** Final prices: no IVA breakdown. */
    public function included(): static
    {
        return $this->state(fn () => ['vat_mode' => VatMode::Included, 'vat_rate' => null]);
    }

    /** Net prices plus IVA. */
    public function itemized(string $rate = '21.00'): static
    {
        return $this->state(fn () => ['vat_mode' => VatMode::Itemized, 'vat_rate' => $rate]);
    }

    /** Diagnosis fee to discount from the total (initial quote with deductible fee). */
    public function withDeduction(string $amount = '5000.00'): static
    {
        return $this->state(fn () => ['deduction_amount' => $amount]);
    }

    // ---------------------------------------------------------------------
    // Status
    // ---------------------------------------------------------------------

    public function draft(): static
    {
        return $this->state(fn () => ['status' => QuoteStatus::Draft, 'number' => null, 'snapshot' => null]);
    }

    public function sent(): static
    {
        return $this->sentWith(QuoteStatus::Sent);
    }

    public function accepted(string $channel = 'counter'): static
    {
        return $this->sentWith(QuoteStatus::Accepted, [
            'decided_at' => now(),
            'decided_by' => $channel === QuoteDecisionChannel::PublicLink->value ? null : User::factory(),
            'decision_channel' => $channel,
            'decision_ip' => $channel === QuoteDecisionChannel::PublicLink->value ? '203.0.113.10' : null,
        ]);
    }

    public function rejected(string $channel = 'counter', ?string $reason = 'Le resultó caro.'): static
    {
        return $this->sentWith(QuoteStatus::Rejected, [
            'decided_at' => now(),
            'decided_by' => $channel === QuoteDecisionChannel::PublicLink->value ? null : User::factory(),
            'decision_channel' => $channel,
            'decision_ip' => $channel === QuoteDecisionChannel::PublicLink->value ? '203.0.113.10' : null,
            'rejection_reason' => $reason,
        ]);
    }

    /** Replaced by a newer revision. */
    public function superseded(): static
    {
        return $this->sentWith(QuoteStatus::Superseded);
    }

    /** Past its validity and marked by the daily command. */
    public function expired(): static
    {
        return $this->sentWith(QuoteStatus::Expired, [
            'sent_at' => now()->subDays(20),
            'valid_until' => now()->subDays(5)->toDateString(),
        ]);
    }

    /** Sent, but its valid_until already passed and the daily command did not run yet. */
    public function sentPastValidity(): static
    {
        return $this->sentWith(QuoteStatus::Sent, [
            'sent_at' => now()->subDays(20),
            'valid_until' => now()->subDays(2)->toDateString(),
        ]);
    }

    /** Accepted by the staff after it expired. */
    public function acceptedLate(): static
    {
        return $this->accepted('phone')->state(fn () => [
            'accepted_late' => true,
            'sent_at' => now()->subDays(20),
            'valid_until' => now()->subDays(5)->toDateString(),
        ]);
    }

    /** Revision n of an earlier quote: same number, new revision. */
    public function revisionOf(Quote $previous): static
    {
        return $this->state(fn () => [
            'work_order_id' => $previous->work_order_id,
            'number' => $previous->number,
            'revision' => $previous->revision + 1,
            'previous_quote_id' => $previous->id,
            'kind' => $previous->kind,
            'vat_mode' => $previous->vat_mode,
            'vat_rate' => $previous->vat_rate,
        ]);
    }

    // ---------------------------------------------------------------------
    // Lines
    // ---------------------------------------------------------------------

    /**
     * Adds lines (labor 1 x 10.000,00 and a part 2 x 1.234,56 by default) and
     * recalculates the amounts from them according to the VAT mode.
     *
     * @param  list<array{kind?: string, description?: string, quantity: string, unit_price: string}>|null  $lines
     */
    public function withLines(?array $lines = null): static
    {
        $lines ??= [
            ['kind' => 'labor', 'description' => 'Mano de obra', 'quantity' => '1.00', 'unit_price' => '10000.00'],
            ['kind' => 'part', 'description' => 'Conector de carga', 'quantity' => '2.00', 'unit_price' => '1234.56'],
        ];

        return $this->afterCreating(function (Quote $quote) use ($lines) {
            $subtotal = 0.0;

            foreach (array_values($lines) as $i => $line) {
                $lineTotal = round((float) $line['quantity'] * (float) $line['unit_price'], 2);
                $subtotal += $lineTotal;

                QuoteLine::factory()->create([
                    'quote_id' => $quote->id,
                    'kind' => $line['kind'] ?? QuoteLineKind::Part->value,
                    'description' => $line['description'] ?? 'Repuesto',
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'line_total' => number_format($lineTotal, 2, '.', ''),
                    'sort_order' => $i + 1,
                ]);
            }

            $subtotal = round($subtotal, 2);
            $vat = $quote->vat_mode === VatMode::Itemized ? round($subtotal * (float) $quote->vat_rate / 100, 2) : 0.0;
            $total = round($subtotal + $vat, 2);
            $deduction = (float) $quote->deduction_amount;

            $quote->forceFill([
                'subtotal' => number_format($subtotal, 2, '.', ''),
                'vat_amount' => number_format($vat, 2, '.', ''),
                'total' => number_format($total, 2, '.', ''),
                'amount_due' => number_format(max(0, $total - $deduction), 2, '.', ''),
            ])->saveQuietly();
        });
    }

    /**
     * Sent-and-beyond states: number, send data and validity, plus a minimal snapshot.
     *
     * @param  array<string, mixed>  $extra
     */
    private function sentWith(QuoteStatus $status, array $extra = []): static
    {
        return $this->state(fn (array $attrs) => [
            'status' => $status,
            'number' => $attrs['number'] ?? $this->nextNumber(),
            'sent_at' => now()->subDay(),
            'sent_by' => User::factory()->technician(),
            'valid_until' => now()->addDays(14)->toDateString(),
            'estimated_delivery_on' => now()->addDays(5)->toDateString(),
            'snapshot' => ['quote' => ['kind' => (($kind = $attrs['kind'] ?? QuoteKind::Initial) instanceof QuoteKind ? $kind->value : $kind), 'revision' => $attrs['revision'] ?? 1]],
            ...$extra,
        ]);
    }

    private function nextNumber(): int
    {
        // Above any number a test sets by hand and unique within the process.
        return 100000 + ++self::$number;
    }
}
