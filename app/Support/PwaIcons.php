<?php

namespace App\Support;

use App\Models\BusinessProfile;
use Illuminate\Support\Facades\Storage;

/**
 * PWA icons (192 and 512): the business logo centered on a white background,
 * drawn with GD and kept in the private disk. The file name carries the name
 * of the logo file (random per upload), so changing the logo invalidates the
 * icon. Without a logo (or if it cannot be read) a neutral icon is drawn.
 * They only expose the logo, which is already public.
 */
final class PwaIcons
{
    public const SIZES = [192, 512];

    private const DISK = 'local';

    public static function png(int $size): string
    {
        $disk = Storage::disk(self::DISK);
        $raster = BusinessProfile::current()->logo_raster_path;
        $source = $raster !== null && $disk->exists($raster) ? $raster : null;
        $key = $source !== null ? pathinfo($source, PATHINFO_FILENAME) : 'neutral';
        $path = "pwa/icon-{$size}-{$key}.png";

        if ($disk->exists($path)) {
            return (string) $disk->get($path);
        }

        $png = ($source !== null ? self::fromLogo((string) $disk->get($source), $size) : null) ?? self::neutral($size);

        // Older icons of this size belong to a previous logo.
        foreach ($disk->files('pwa') as $file) {
            if (str_starts_with(basename($file), "icon-{$size}-")) {
                $disk->delete($file);
            }
        }

        $disk->put($path, $png);

        return $png;
    }

    private static function fromLogo(string $contents, int $size): ?string
    {
        $logo = @imagecreatefromstring($contents);

        if ($logo === false) {
            return null;
        }

        $canvas = self::canvas($size);
        $inner = (int) round($size * 0.72);
        $width = imagesx($logo);
        $height = imagesy($logo);
        $ratio = min($inner / $width, $inner / $height);
        $targetWidth = max(1, (int) round($width * $ratio));
        $targetHeight = max(1, (int) round($height * $ratio));

        imagecopyresampled(
            $canvas, $logo,
            intdiv($size - $targetWidth, 2), intdiv($size - $targetHeight, 2), 0, 0,
            $targetWidth, $targetHeight, $width, $height,
        );

        return self::encode($canvas);
    }

    private static function neutral(int $size): string
    {
        $canvas = self::canvas($size);
        $dark = (int) imagecolorallocate($canvas, 31, 41, 55);
        $light = (int) imagecolorallocate($canvas, 255, 255, 255);
        $margin = (int) round($size * 0.18);
        $inner = (int) round($size * 0.36);

        imagefilledrectangle($canvas, $margin, $margin, $size - $margin, $size - $margin, $dark);
        imagefilledrectangle($canvas, $inner, $inner, $size - $inner, $size - $inner, $light);

        return self::encode($canvas);
    }

    private static function canvas(int $size): \GdImage
    {
        $canvas = imagecreatetruecolor($size, $size);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));

        return $canvas;
    }

    private static function encode(\GdImage $canvas): string
    {
        ob_start();
        imagepng($canvas);

        return (string) ob_get_clean();
    }
}
