<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Support\PwaIcons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * PWA (docs/modulos/ordenes-de-trabajo.md 9): dynamic manifest and icons. Both
 * are public because the browser asks for them without cookies; they only
 * expose the business name, its brand color and its (already public) logo.
 */
class PwaController extends Controller
{
    private const NEUTRAL_COLOR = '#1f2937';

    public function manifest(): JsonResponse
    {
        $business = BusinessProfile::current();
        $color = is_string($business->brand_color) && preg_match('/\A#[0-9A-Fa-f]{6}\z/', $business->brand_color) === 1
            ? $business->brand_color
            : self::NEUTRAL_COLOR;

        return response()->json([
            'name' => $business->name,
            'short_name' => Str::limit($business->name, 12, ''),
            'start_url' => route('dashboard', [], false),
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => $color,
            'icons' => array_map(fn (int $size) => [
                'src' => route('pwa.icon', ['size' => $size], false),
                'sizes' => "{$size}x{$size}",
                'type' => 'image/png',
                'purpose' => 'any',
            ], PwaIcons::SIZES),
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    public function icon(int $size): Response
    {
        abort_unless(in_array($size, PwaIcons::SIZES, true), 404);

        return response(PwaIcons::png($size), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
