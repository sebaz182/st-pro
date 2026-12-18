<?php

namespace App\Support;

use App\Models\BusinessProfile;
use App\Models\WorkOrder;

/**
 * What the public link shows (docs/modulos/ordenes-de-trabajo.md 8.2, D1):
 * a closed list of fields. No client name or phone, serial, fault, diagnosis,
 * technician, notes nor password. The amounts only inside "quote", from its snapshot. Step 7 and the future bot reuse it.
 */
final class WorkOrderPublicStatus
{
    /**
     * @return array<string, mixed>
     */
    public static function for(WorkOrder $order, ?string $token = null): array
    {
        $order->loadMissing(['device.type', 'device.brand', 'device.deviceModel']);
        $business = BusinessProfile::current();
        $timezone = BusinessClock::timezone();
        $device = $order->device;
        $pickup = $order->status->value === 'ready_for_pickup' ? AppSettings::instance()->get('workshop.pickup_info') : null;

        return [
            'business' => [
                'name' => $business->name,
                'logo_url' => $business->logoRasterUrl() ?? $business->logoUrl(),
                'blocks' => BusinessDetails::for($business)->blocks(),
            ],
            'code' => $order->code,
            'device' => trim(implode(' ', array_filter([$device?->type?->name, $device?->brand?->name, $device?->deviceModel?->name]))),
            'received_on' => $order->received_at?->timezone($timezone)->format('d/m/Y'),
            'status_label' => $order->status->label(),
            'status_text' => $order->status->clientText(),
            'status_since' => $order->status_changed_at?->timezone($timezone)->format('d/m/Y'),
            'estimated_delivery_on' => $order->isOpen() ? $order->estimated_delivery_on?->format('d/m/Y') : null,
            'pickup_info' => is_string($pickup) && trim($pickup) !== '' ? trim($pickup) : null,
            'quote' => $token === null ? null : WorkOrderPublicQuote::for($order, $token),
        ];
    }
}
