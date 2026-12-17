<?php

namespace App\Actions\Settings;

use App\Models\User;
use App\Support\BrandTheme;
use Illuminate\Validation\ValidationException;

/**
 * Saves the theme the user works with (light, dark, system or brand). The
 * company theme can only be chosen while the company has it switched on.
 * Returns the effective theme, so the controller can set the cookie.
 */
class UpdateUserTheme
{
    public function handle(User $user, string $theme): string
    {
        if (! in_array($theme, BrandTheme::USER_THEMES, true)) {
            throw ValidationException::withMessages(['theme' => __('validation.in', ['attribute' => __('business.attributes.default_theme')])]);
        }

        if ($theme === 'brand' && ! BrandTheme::companyThemeActive()) {
            throw ValidationException::withMessages(['theme' => __('business.validation.theme_brand_inactive')]);
        }

        // A preference, not business data: it is not logged and does not count as an edit of the user.
        $user->forceFill(['theme' => $theme])->saveQuietly();

        return $theme;
    }
}
