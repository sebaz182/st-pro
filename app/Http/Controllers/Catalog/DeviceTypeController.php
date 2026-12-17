<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\DeleteCatalogItem;
use App\Actions\Catalog\SaveDeviceType;
use App\Actions\Catalog\ToggleCatalogItem;
use App\Http\Concerns\FiltersCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\SaveDeviceTypeRequest;
use App\Http\Requests\Catalog\ToggleCatalogItemRequest;
use App\Models\DeviceType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Equipos > Tipos (settings.workshop).
 */
class DeviceTypeController extends Controller
{
    use FiltersCatalog;

    private const PER_PAGE = 20;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', DeviceType::class);

        $filters = $this->baseFilters($request);

        $types = DeviceType::query()
            ->withExists(['models as has_models', 'commonFaults as has_faults', 'devices as has_trashed_devices' => fn ($query) => $query->onlyTrashed()])
            ->withCount('devices')
            ->when($filters['q'] !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($filters['q'], '\\%_').'%'))
            ->when($filters['status'], fn ($query, string $status) => $query->where('is_active', $status === 'active'))
            ->ordered()
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (DeviceType $type) => [
                'id' => $type->id,
                'name' => $type->name,
                'requires_imei' => $type->requires_imei,
                'sort_order' => $type->sort_order,
                'is_active' => $type->is_active,
                'accessory_options' => $type->accessory_options ?? [],
                'intake_checklist' => $type->intake_checklist ?? [],
                'devices_count' => $type->devices_count,
                'in_use' => $type->devices_count > 0 || $type->has_models || $type->has_faults || $type->has_trashed_devices,
            ]);

        return Inertia::render('settings/catalog/Types', [
            'types' => $types,
            'filters' => $filters,
        ]);
    }

    public function store(SaveDeviceTypeRequest $request, SaveDeviceType $save): RedirectResponse
    {
        $save->handle(null, $request->typeData());

        return to_route('catalog.types.index')->with('success', __('catalog.flash.type_created'));
    }

    public function update(SaveDeviceTypeRequest $request, DeviceType $deviceType, SaveDeviceType $save): RedirectResponse
    {
        $save->handle($deviceType, $request->typeData());

        return back()->with('success', __('catalog.flash.type_updated'));
    }

    public function toggle(ToggleCatalogItemRequest $request, DeviceType $deviceType, ToggleCatalogItem $toggle): RedirectResponse
    {
        $this->authorize('update', $deviceType);

        $toggle->handle($deviceType, $request->boolean('is_active'));

        return back()->with('success', __($request->boolean('is_active') ? 'catalog.flash.type_activated' : 'catalog.flash.type_deactivated'));
    }

    public function destroy(DeviceType $deviceType, DeleteCatalogItem $delete): RedirectResponse
    {
        $this->authorize('delete', $deviceType);

        return back()->with('success', $delete->handle($deviceType)
            ? __('catalog.flash.type_deleted')
            : __('catalog.flash.type_in_use'));
    }
}
