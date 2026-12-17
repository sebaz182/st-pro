<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\UpdateBusinessLogo;
use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public on purpose: the login page and the mails show the logo. Only the
 * files that are the current logo are served; the random file name acts as
 * the cache version, so the response is immutable.
 */
class BrandLogoController extends Controller
{
    private const TYPES = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'svg' => 'image/svg+xml',
    ];

    public function show(string $file): Response
    {
        $profile = BusinessProfile::current();
        $disk = Storage::disk(UpdateBusinessLogo::DISK);

        $path = collect([$profile->logo_path, $profile->logo_raster_path])
            ->filter()
            ->first(fn (string $candidate) => basename($candidate) === $file);

        abort_if($path === null || ! $disk->exists($path), 404);

        $extension = pathinfo($file, PATHINFO_EXTENSION);

        return response($disk->get($path), 200, [
            'Content-Type' => self::TYPES[$extension],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            // Even if the SVG is opened directly, it cannot run anything.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'Content-Disposition' => 'inline; filename="logo.'.$extension.'"',
        ]);
    }
}
