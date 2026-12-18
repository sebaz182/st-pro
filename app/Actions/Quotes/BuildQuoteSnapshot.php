<?php

namespace App\Actions\Quotes;

use App\Enums\VatMode;
use App\Models\BusinessProfile;
use App\Models\Quote;
use App\Models\QuoteLine;
use App\Support\AppSettings;
use App\Support\BusinessClock;
use App\Support\BusinessDetails;

/**
 * Data of a quote as it goes out (docs/modulos/presupuestos.md 4.4): the single
 * source of the PDF and of the public link. It is stored in quotes.snapshot and
 * documents.snapshot, so it NEVER holds the device password, the pickup code,
 * the public token nor internal notes. Amounts stay as decimal strings.
 *
 * With $draft it describes a draft for the preview: no code, no validity.
 */
class BuildQuoteSnapshot
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Quote $quote, bool $draft = false): array
    {
        $quote->loadMissing('lines');
        $order = $quote->workOrder;
        $order->loadMissing(['client', 'device.type', 'device.brand', 'device.deviceModel']);

        $business = BusinessProfile::current();
        $details = BusinessDetails::for($business);
        $client = $order->client;
        $device = $order->device;
        $timezone = BusinessClock::timezone();
        $settings = AppSettings::instance();
        $issued = $draft ? BusinessClock::now() : ($quote->sent_at?->timezone($timezone) ?? BusinessClock::now());
        $included = $quote->vat_mode === VatMode::Included;
        $pricesText = trim((string) $settings->get('workshop.prices_text', ''));
        $deduction = (float) $quote->deduction_amount;

        return [
            'business' => [
                'name' => $business->name,
                'blocks' => $details->blocks(),
                'footer' => $details->footer(),
                'logo_path' => $business->logo_raster_path,
                'currency_symbol' => $business->currency_symbol ?: '$',
            ],
            'order' => [
                'code' => $order->code,
                'received_at' => $order->received_at?->timezone($timezone)->format('d/m/Y'),
            ],
            'client' => [
                'name' => $client?->name,
                'document' => $client?->document_number
                    ? trim(($client->document_type?->label() ?? '').' '.$client->document_number)
                    : null,
                'mobile_phone' => $client?->mobile_phone,
            ],
            'device' => [
                'type' => $device?->type?->name,
                'brand' => $device?->brand?->name,
                'model' => $device?->deviceModel?->name,
                'variant' => $device?->variant,
                'serial_label' => __($device?->type?->requires_imei ? 'devices.attributes.imei' : 'devices.attributes.serial_number'),
                'serial_number' => $device?->serial_number,
            ],
            'diagnosis' => $order->diagnosis,
            'quote' => [
                'code' => $draft ? null : $quote->code,
                'number' => $draft ? null : $quote->number,
                'revision' => $quote->revision,
                'kind' => $quote->kind->value,
                'kind_label' => $quote->kind->label(),
                'issued_on' => $issued->format('d/m/Y'),
                'lines' => $quote->lines->map(fn (QuoteLine $line) => [
                    'kind_label' => $line->kind->label(),
                    'description' => $line->description,
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unit_price,
                    'line_total' => $line->line_total,
                ])->all(),
                'vat_mode' => $quote->vat_mode->value,
                'vat_rate' => $included ? null : $quote->vat_rate,
                'subtotal' => $quote->subtotal,
                'vat_amount' => $quote->vat_amount,
                'total' => $quote->total,
                'prices_text' => $included ? ($pricesText !== '' ? $pricesText : __('quotes.default_prices_text')) : null,
                'deduction_amount' => $quote->deduction_amount,
                'deduction_label' => $deduction > 0 ? __('quotes.pdf.deduction') : null,
                'amount_due' => $quote->amount_due,
                'valid_until' => $draft ? null : $quote->valid_until?->format('d/m/Y'),
                'estimated_delivery_on' => ($draft ? $order->estimated_delivery_on : $quote->estimated_delivery_on)?->format('d/m/Y'),
                'notes_for_client' => $quote->notes_for_client,
                // Whether the client could answer from the link when it was issued (the QR legend).
                'public_decision' => $settings->bool('workshop.public_quote_decision', true),
            ],
        ];
    }
}
