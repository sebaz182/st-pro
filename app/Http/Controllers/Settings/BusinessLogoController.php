<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\UpdateBusinessLogo;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreBusinessLogoRequest;
use App\Models\BusinessProfile;
use Illuminate\Http\RedirectResponse;

class BusinessLogoController extends Controller
{
    public function store(StoreBusinessLogoRequest $request, UpdateBusinessLogo $action): RedirectResponse
    {
        $action->handle($request->file('logo'), $request->file('logo_raster'));

        return to_route('business.edit')->with('success', __('business.flash.logo_updated'));
    }

    public function destroy(UpdateBusinessLogo $action): RedirectResponse
    {
        $this->authorize('update', BusinessProfile::class);

        $action->handle(null);

        return to_route('business.edit')->with('success', __('business.flash.logo_removed'));
    }
}
