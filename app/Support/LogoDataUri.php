<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * The raster logo of the business as a data URI, so a PDF never reads files nor URLs.
 */
final class LogoDataUri
{
    public static function for(?string $path): ?string
    {
        $disk = Storage::disk('local');

        if ($path === null || ! $disk->exists($path)) {
            return null;
        }

        $mime = str_ends_with($path, '.jpg') ? 'image/jpeg' : 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) $disk->get($path));
    }
}
