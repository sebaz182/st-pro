<?php

namespace App\Actions\WorkOrders;

use App\Models\BusinessProfile;
use App\Models\WorkOrder;
use App\Support\AppSettings;
use App\Support\BusinessClock;
use App\Support\BusinessDetails;

/**
 * Data of the intake receipt, the single source of the A4 document (docs
 * 8.1). It is stored in documents.snapshot, so it NEVER holds the device
 * password, the pickup code nor the public token: the view reads the code and
 * the QR addresses from the work order when it renders.
 */
class BuildIntakeReceiptSnapshot
{
    /**
     * @return array<string, mixed>
     */
    public function handle(WorkOrder $order): array
    {
        $order->loadMissing([
            'client',
            'device.type',
            'device.brand',
            'device.deviceModel',
            'creator:id,name',
        ]);

        $business = BusinessProfile::current();
        $details = BusinessDetails::for($business);
        $client = $order->client;
        $device = $order->device;
        $timezone = BusinessClock::timezone();
        $fee = (float) $order->diagnosis_fee;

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
                'number' => $order->number,
                'received_at' => $order->received_at?->timezone($timezone)->format('d/m/Y H:i'),
                'received_by' => $order->creator?->name,
                'brought_by_name' => $order->brought_by_name,
                'brought_by_phone' => $order->brought_by_phone,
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
            'problem' => [
                'description' => $order->problem_description,
                'faults' => array_values(array_filter(array_map(
                    fn ($fault) => is_array($fault) ? ($fault['name'] ?? null) : null,
                    $order->reported_faults ?? [],
                ))),
            ],
            'checklist' => array_values(array_map(fn (array $item) => [
                'label' => (string) ($item['label'] ?? $item['key'] ?? ''),
                'result' => $item['result'] ?? 'untested',
                'result_label' => __('work_orders.checklist_results.'.($item['result'] ?? 'untested')),
                'note' => $item['note'] ?? null,
            ], $order->intake_checklist ?? [])),
            'accessories' => $order->accessories ?? [],
            'accessories_other' => $order->accessories_other,
            'physical_condition' => $order->physical_condition,
            'data_backup_authorized' => (bool) $order->data_backup_authorized,
            // Only whether one was given, never its value.
            'password_informed' => $order->hasDevicePassword(),
            'diagnosis' => [
                'fee' => $fee,
                'fee_text' => $fee > 0 ? __('work_orders.receipt.fee_to_pay', ['amount' => $this->money($fee, $business->currency_symbol ?: '$')]) : null,
                'fee_note' => $order->diagnosis_fee_note,
            ],
            'terms' => $this->terms(),
        ];
    }

    private function terms(): string
    {
        $configured = AppSettings::instance()->get('workshop.intake_terms');

        return is_string($configured) && trim($configured) !== '' ? trim($configured) : __('work_orders.receipt.default_terms');
    }

    private function money(float $amount, string $symbol): string
    {
        return $symbol.' '.number_format($amount, 2, ',', '.');
    }
}
