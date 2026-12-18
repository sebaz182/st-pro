<?php

namespace App\Actions\WorkOrders;

use App\Models\WorkOrder;
use App\Support\AppSettings;
use App\Support\AppUrl;
use App\Support\BusinessClock;
use App\Support\PdfRenderer;
use App\Support\QrCode;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * Thermal label of the device (docs/modulos/ordenes-de-trabajo.md 8.1): never
 * stored, always ONE label per print. HTML with @page of the configured size
 * (default) or PDF with a custom paper (mm x 72 / 25.4 points) for drivers
 * that prefer it. The QR is the internal one: /ot/{number}, which asks for a
 * login and respects permissions. Black and white, no sensitive data.
 */
class RenderWorkOrderLabel
{
    public const WIDTH_RANGE = [30, 120];

    public const HEIGHT_RANGE = [15, 120];

    /**
     * @return array<string, mixed>
     */
    public function data(WorkOrder $order, bool $png): array
    {
        $order->loadMissing(['client', 'device.type', 'device.brand', 'device.deviceModel']);
        $settings = AppSettings::instance();
        $width = $this->clamp((int) $settings->get('workshop.label_width_mm', 62), self::WIDTH_RANGE);
        $height = $this->clamp((int) $settings->get('workshop.label_height_mm', 29), self::HEIGHT_RANGE);
        $url = AppUrl::route('work-orders.short', ['number' => $order->number]);

        return [
            'code' => $order->code,
            'client' => Str::limit((string) $order->client?->name, 32, '…'),
            'phone' => $order->client?->mobile_phone,
            'received_on' => $order->received_at?->timezone(BusinessClock::timezone())->format('d/m/Y'),
            'device' => trim(implode(' ', array_filter([$order->device?->type?->name, $order->device?->brand?->name, $order->device?->deviceModel?->name]))),
            'qr' => $png ? QrCode::png($url) : QrCode::svg($url),
            'width_mm' => $width,
            'height_mm' => $height,
            // A narrow label gets smaller type and QR.
            'compact' => $width < 55 || $height < 35,
        ];
    }

    public function html(WorkOrder $order): string
    {
        return View::make('labels.label-print', $this->data($order, false))->render();
    }

    public function pdf(WorkOrder $order): string
    {
        $data = $this->data($order, true);

        return PdfRenderer::render('labels.label', $data, [0, 0, PdfRenderer::points($data['width_mm']), PdfRenderer::points($data['height_mm'])]);
    }

    /**
     * @param  array{0: int, 1: int}  $range
     */
    private function clamp(int $value, array $range): int
    {
        return max($range[0], min($range[1], $value));
    }
}
