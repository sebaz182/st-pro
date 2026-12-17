<?php

namespace App\Support;

use App\Models\BusinessProfile;
use App\Models\User;

/**
 * What the interface needs to paint the brand (docs/proyecto.md 4.2.1):
 * shared props, the <style id="brand-theme"> block and the theme that
 * applies to each user. Public data only: it also reaches guests (login).
 */
final class BrandTheme
{
    public const USER_THEMES = ['light', 'dark', 'system', 'brand'];

    /**
     * Whether the company theme is switched on and has colors.
     */
    public static function companyThemeActive(?BusinessProfile $business = null): bool
    {
        $business ??= BusinessProfile::current();

        return $business->theme_enabled && is_array($business->theme) && $business->theme !== [];
    }

    /**
     * Variables of the company theme when it is active, otherwise null.
     *
     * @return array<string, string>|null
     */
    public static function companyVariables(?BusinessProfile $business = null): ?array
    {
        $business ??= BusinessProfile::current();

        return self::companyThemeActive($business) ? ThemePalette::variables($business->theme) : null;
    }

    /**
     * Theme that applies when the user has not chosen one (or lost the one
     * they had): the setting "appearance.default_theme", the company theme
     * if it is active, otherwise "system".
     */
    public static function defaultTheme(): string
    {
        $default = AppSettings::instance()->get('appearance.default_theme');

        if (is_string($default) && in_array($default, self::USER_THEMES, true) && ($default !== 'brand' || self::companyThemeActive())) {
            return $default;
        }

        return self::companyThemeActive() ? 'brand' : 'system';
    }

    /**
     * Effective theme: the user's, falling back to the default when they
     * have none or chose "brand" and the company switched it off. Guests use
     * the "theme" cookie when it holds a valid value.
     */
    public static function effectiveTheme(?User $user, ?string $cookie = null): string
    {
        $chosen = $user !== null ? $user->theme : $cookie;

        if (! is_string($chosen) || ! in_array($chosen, self::USER_THEMES, true)) {
            return self::defaultTheme();
        }

        if ($chosen === 'brand' && ! self::companyThemeActive()) {
            return self::defaultTheme();
        }

        return $chosen;
    }

    /**
     * Shared prop "brand".
     *
     * @return array{name: string, logo_url: string|null, favicon_url: string|null, light: array<string, string>|null, dark: array<string, string>|null, company: array<string, string>|null, company_base: string|null, theme_enabled: bool}
     */
    public static function props(): array
    {
        $business = BusinessProfile::current();
        $colors = BrandColor::fromHex($business->brand_color);
        $active = self::companyThemeActive($business);

        return [
            'name' => $business->name,
            'logo_url' => $business->logoUrl(),
            'favicon_url' => $business->logoRasterUrl() ?? $business->logoUrl(),
            'light' => $colors['light'] ?? null,
            'dark' => $colors['dark'] ?? null,
            'company' => $active ? ThemePalette::variables($business->theme) : null,
            'company_base' => $active ? ThemePalette::normalize($business->theme)['base'] : null,
            'theme_enabled' => $active,
        ];
    }

    /**
     * Contents of <style id="brand-theme">: "html:root", "html.dark" and
     * "html.theme-brand" blocks. The "html" prefix gives them more weight than
     * the ":root" and ".dark" of app.css, which loads after this block and
     * would otherwise win the tie. It is CSS that comes from the server, so
     * only values with the shape of a variable ("H S% L%") are printed.
     */
    public static function css(): string
    {
        $props = self::props();
        $css = '';

        foreach (['html:root' => $props['light'], 'html.dark' => $props['dark'], 'html.theme-brand' => $props['company']] as $selector => $variables) {
            if ($variables !== null) {
                $css .= $selector.'{'.self::declarations($variables).'}';
            }
        }

        return $css;
    }

    /**
     * Classes of <html> for the theme ("system" is resolved by a script in the browser).
     */
    public static function htmlClasses(string $theme): string
    {
        return match ($theme) {
            'dark' => 'dark',
            'brand' => 'theme-brand'.((self::props()['company_base'] ?? 'light') === 'dark' ? ' dark' : ''),
            default => '',
        };
    }

    /**
     * @param  array<string, string>  $variables
     */
    private static function declarations(array $variables): string
    {
        $css = '';

        foreach ($variables as $name => $value) {
            if (preg_match('/^--[a-z-]+$/', $name) === 1 && preg_match('/^\d+(\.\d+)? \d+(\.\d+)?% \d+(\.\d+)?%$/', $value) === 1) {
                $css .= "{$name}:{$value};";
            }
        }

        return $css;
    }
}
