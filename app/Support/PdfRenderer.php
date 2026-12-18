<?php

namespace App\Support;

use Barryvdh\DomPDF\PDF;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;

/**
 * dompdf locked down (docs/modulos/ordenes-de-trabajo.md 8.1): no remote
 * resources, no PHP, no JavaScript and the chroot in resources/views. Logo and
 * QR travel as data URIs, so nothing else is read from disk.
 */
final class PdfRenderer
{
    /**
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        return [
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'chroot' => resource_path('views'),
            'defaultFont' => 'DejaVu Sans',
            'fontDir' => storage_path('app/private/dompdf'),
            'fontCache' => storage_path('app/private/dompdf'),
        ];
    }

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}|string  $paper  "a4" or [0, 0, width, height] in points
     * @param  array<string, mixed>  $data
     */
    public static function render(string $view, array $data, array|string $paper = 'a4'): string
    {
        $previous = (int) ini_get('max_execution_time');
        set_time_limit(60);

        try {
            File::ensureDirectoryExists(storage_path('app/private/dompdf'));

            /** @var PDF $pdf */
            $pdf = app('dompdf.wrapper');
            $pdf->setOptions(self::options(), true);
            $pdf->setPaper($paper, 'portrait');
            $pdf->loadHTML(View::make($view, $data)->render());

            return $pdf->output();
        } finally {
            set_time_limit($previous);
        }
    }

    /**
     * Millimeters to points (the unit of dompdf's custom paper).
     */
    public static function points(int|float $millimeters): float
    {
        return round($millimeters * 72 / 25.4, 2);
    }
}
