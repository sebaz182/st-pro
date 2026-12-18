<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\UpdateWorkshopSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateWorkshopSettingsRequest;
use App\Support\WorkshopSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configuración > Taller: only what Step 4 uses (decision D2).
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
