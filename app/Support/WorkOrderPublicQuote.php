<?php

namespace App\Support;

use App\Enums\QuoteStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Quote;
use App\Models\WorkOrder;

/**
 * The quote part of the public link (docs/modulos/presupuestos.md 6.1): a
 * closed list read from the SNAPSHOT of the quote, never from the live work
 * order. No client data, serial, diagnosis, internal notes, IP nor who decided.
 * The PDF is not offered (it holds personal data).
 */
final class WorkOrderPublicQuote
{
    /**
     * @return array<string, mixed>|null
     */
    public static function for(WorkOrder $order, string $token): ?array
    {
        $pending = $order->quotes()->reorder()->whereIn('status', QuoteStatus::valuesOf(QuoteStatus::pending()))->latest('id')->first();

        if ($pending !== null) {
            return self::pending($order, $pending, $token);
        }

        $last = $order->quotes()->reorder()
            ->whereIn('status', [QuoteStatus::Accepted->value, QuoteStatus::Rejected->value])
            ->latest('id')->first();

        $newest = $order->quotes()->reorder()->where('status', '!=', QuoteStatus::Draft->value)->latest('id')->first();

        // Only when the last quote that went out was the one decided (not a superseded one).
        if ($last === null || $newest === null || $newest->id !== $last->id) {
            return null;
        }

        $date = $last->decided_at?->timezone(BusinessClock::timezone())->format('d/m/Y');

        return [
            'state' => 'decided',
            'text' => __($last->status === QuoteStatus::Accepted ? 'quotes.public.accepted' : 'quotes.public.rejected', ['date' => $date]),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function pending(WorkOrder $order, Quote $quote, string $token): ?array
    {
        $snapshot = $quote->snapshot;

        // A quote without snapshot never went out through SendQuote: nothing to show.
        if (! is_array($snapshot) || ! isset($snapshot['quote'])) {
            return null;
        }

        $data = $snapshot['quote'];
        $symbol = (string) ($snapshot['business']['currency_symbol'] ?? '$');
        $money = fn ($value) => $symbol.' '.number_format((float) $value, 2, ',', '.');
        $qty = fn ($value) => str_replace('.', ',', rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.'));
        $expired = $quote->isEffectivelyExpired();
        $enabled = AppSettings::instance()->bool('workshop.public_quote_decision', true);
        $decidable = ! $expired && $enabled && $order->status === WorkOrderStatus::AwaitingApproval;

        return [
            'state' => 'pending',
            'availability' => $expired ? 'expired' : ($enabled ? 'decidable' : 'contact'),
            'decidable' => $decidable,
            'code' => $data['code'] ?? null,
            'kind_label' => $data['kind_label'] ?? '',
            'issued_on' => $data['issued_on'] ?? null,
            'revision' => $quote->revision,
            'lines' => array_map(fn (array $line) => [
                'description' => (string) $line['description'],
                'quantity' => $qty($line['quantity']),
                'unit_price' => $money($line['unit_price']),
                'line_total' => $money($line['line_total']),
            ], $data['lines'] ?? []),
            'itemized' => ($data['vat_mode'] ?? null) === 'itemized',
            'vat_rate' => isset($data['vat_rate']) ? $qty($data['vat_rate']) : null,
            'subtotal' => $money($data['subtotal'] ?? 0),
            'vat_amount' => $money($data['vat_amount'] ?? 0),
            'prices_text' => $data['prices_text'] ?? null,
            'total' => $money($data['total'] ?? 0),
            'deduction_label' => $data['deduction_label'] ?? null,
            'deduction_amount' => $money($data['deduction_amount'] ?? 0),
            'amount_due' => $money($data['amount_due'] ?? 0),
            'valid_until' => $data['valid_until'] ?? null,
            'estimated_delivery_on' => $data['estimated_delivery_on'] ?? null,
            'notes_for_client' => $data['notes_for_client'] ?? null,
            'urls' => $decidable ? [
                'accept' => route('public-quote.accept', ['token' => $token, 'number' => $quote->number]),
                'reject' => route('public-quote.reject', ['token' => $token, 'number' => $quote->number]),
            ] : null,
        ];
    }
}
