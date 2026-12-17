<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\UpdateBusinessProfile;
use App\Enums\Province;
use App\Enums\TaxCondition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PreviewBusinessThemeRequest;
use App\Http\Requests\Settings\UpdateBusinessProfileRequest;
use App\Models\BusinessProfile;
use App\Support\AppSettings;
use App\Support\BrandColor;
use App\Support\BrandTheme;
use App\Support\BusinessDetails;
use App\Support\ThemePalette;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Negocio: data, logo, appearance and regional options in one
 * screen (docs/proyecto.md 4.4). The logo has its own routes.
 */
class BusinessProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        $this->authorize('view', BusinessProfile::class);

        $business = BusinessProfile::current();
        $theme = ThemePalette::normalize($business->theme ?? []);

        return Inertia::render('settings/Business', [
            'business' => [
                'name' => $business->isConfigured() ? $business->name : '',
                'legal_name' => $business->legal_name,
                'tax_id' => $business->tax_id,
                'tax_condition' => $business->tax_condition?->value,
                'street' => $business->street,
                'city' => $business->city,
                'province' => $business->province?->value,
                'postal_code' => $business->postal_code,
                'phone' => $business->phone,
                'whatsapp' => $business->whatsapp,
                'email' => $business->email,
                'website' => $business->website,
                'social_media' => $business->social_media ?? [],
                'opening_hours_text' => $business->opening_hours_text,
                'document_footer' => $business->document_footer,
                'brand_color' => $business->brand_color,
                'theme' => $theme,
                'theme_enabled' => (bool) $business->theme_enabled,
                'timezone' => $business->timezone ?: BusinessProfile::DEFAULT_TIMEZONE,
                'currency_code' => $business->currency_code ?: 'ARS',
                'currency_symbol' => $business->currency_symbol ?: '$',
                'logo_url' => $business->logoUrl(),
                'has_logo_raster' => $business->logo_raster_path !== null,
                'is_configured' => $business->isConfigured(),
            ],
            // Setting as stored (null = automatic) and the theme that results from it.
            'default_theme' => AppSettings::instance()->get('appearance.default_theme'),
            'effective_default_theme' => BrandTheme::defaultTheme(),
            'theme_preview' => ThemePalette::build($theme),
            'details' => [
                'blocks' => BusinessDetails::for($business)->blocks(),
                'footer' => BusinessDetails::for($business)->footer(),
            ],
            'options' => [
                'provinces' => Province::options(),
                'tax_conditions' => TaxCondition::businessOptions(),
                'timezones' => $this->timezones(),
                'user_themes' => array_map(
                    fn (string $theme) => ['value' => $theme, 'label' => __("business.themes.{$theme}")],
                    BrandTheme::USER_THEMES,
                ),
                'palettes' => ThemePalette::presets(),
                'brand_colors' => ThemePalette::suggestedBrandColors(),
                'social_networks' => array_map(
                    fn (string $network) => ['value' => $network, 'label' => __("business.social_networks.{$network}")],
                    UpdateBusinessProfileRequest::NETWORKS,
                ),
            ],
            'can' => [
                'update' => $request->user()->can('update', BusinessProfile::class),
            ],
        ]);
    }

    public function update(UpdateBusinessProfileRequest $request, UpdateBusinessProfile $action): RedirectResponse
    {
        $action->handle($request->profileData(), $request->validated('default_theme'));

        return to_route('business.edit')->with('success', __('business.flash.updated'));
    }

    /**
     * Live preview: variables and contrast warnings for colors that are not
     * saved yet. Nothing is written.
     */
    public function previewTheme(PreviewBusinessThemeRequest $request): JsonResponse
    {
        $theme = ThemePalette::build((array) $request->validated('theme', []));

        return response()->json([
            'brand' => BrandColor::fromHex($request->validated('brand_color')),
            'theme' => $theme,
        ]);
    }

    /**
     * Time zone identifiers, Argentina first.
     *
     * @return list<string>
     */
    private function timezones(): array
    {
        $all = DateTimeZone::listIdentifiers();
        $argentina = array_values(array_filter($all, fn (string $zone) => str_starts_with($zone, 'America/Argentina/')));

        return [...$argentina, ...array_values(array_diff($all, $argentina))];
    }
}
