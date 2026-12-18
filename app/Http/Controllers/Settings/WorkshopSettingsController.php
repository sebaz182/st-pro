<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\UpdateWorkshopSettings;
use App\Enums\VatMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateWorkshopSettingsRequest;
use App\Support\WorkshopSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configuración > Taller: what Step 4 uses plus the quote parameters of Step 5.
 */
class WorkshopSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $this->authorize('view', WorkshopSettings::class);

        return Inertia::render('settings/Workshop', [
            'settings' => WorkshopSettings::values(),
            // Lowest value the "next number" accepts (the numbering never goes down).
            'min_next_number' => WorkshopSettings::lastNumber() + 1,
            'default_terms' => __('work_orders.receipt.default_terms'),
            'default_prices_text' => __('quotes.default_prices_text'),
            'vat_modes' => array_map(fn (VatMode $mode) => ['value' => $mode->value, 'label' => $mode->label()], VatMode::cases()),
            'vat_rates' => ['10.50', '21.00', '27.00'],
            'quote_limits' => ['validity_days' => [1, 90]],
            'label_limits' => ['width' => [30, 120], 'height' => [15, 120]],
            'can' => ['update' => $request->user()->can('update', WorkshopSettings::class)],
        ]);
    }

    public function update(UpdateWorkshopSettingsRequest $request, UpdateWorkshopSettings $action): RedirectResponse
    {
        $action->handle($request->validated());

        return to_route('workshop-settings.edit')->with('success', __('work_orders.settings.saved'));
    }
}
