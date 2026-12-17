<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\UpdateUserTheme;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateAppearanceRequest;
use App\Support\BrandTheme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My profile > Apariencia: the theme each user works with (docs 4.2.1 A).
 */
class AppearanceController extends Controller
{
    public const COOKIE = 'theme';

    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Appearance', [
            'theme' => BrandTheme::effectiveTheme($request->user()),
            'chosen' => $request->user()->theme,
            'themes' => array_map(fn (string $theme) => [
                'value' => $theme,
                'label' => __("business.themes.{$theme}"),
                'available' => $theme !== 'brand' || BrandTheme::companyThemeActive(),
            ], BrandTheme::USER_THEMES),
        ]);
    }

    public function update(UpdateAppearanceRequest $request, UpdateUserTheme $action): RedirectResponse
    {
        $theme = $action->handle($request->user(), $request->validated('theme'));

        // Not httpOnly: the browser script reads it to paint the first load
        // without flashing (excluded from cookie encryption in bootstrap/app.php).
        return back()->withCookie(cookie(self::COOKIE, $theme, 60 * 24 * 365, '/', null, null, false, false, 'lax'));
    }
}
