<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode as Generator;
use chillerlan\QRCode\QROptions;

/**
 * QR codes generated on the server (chillerlan/php-qrcode): nothing leaves
 * the machine. Both formats are returned as data URIs, so views and dompdf
 * never fetch anything remote.
 */
final class QrCode
{
    /**
     * PNG as a data URI (what dompdf renders reliably).
     */
    public static function png(string $text, int $scale = 6): string
    {
        return self::render($text, QROutputInterface::GDIMAGE_PNG, $scale);
    }

    /**
     * SVG as a data URI (sharp at any size when printed from the browser).
     */
    public static function svg(string $text): string
    {
        return self::render($text, QROutputInterface::MARKUP_SVG, 6);
    }

    private static function render(string $text, string $type, int $scale): string
    {
        $options = new QROptions([
            'outputType' => $type,
            'outputBase64' => true,
            'eccLevel' => EccLevel::M,
            'scale' => $scale,
            'addQuietzone' => true,
            'quietzoneSize' => 4, // the QR standard's quiet zone: phones read it better on a printed label
            'imageTransparent' => false,
            'svgAddXmlHeader' => false,
        ]);

        return (new Generator($options))->render($text);
    }
}
