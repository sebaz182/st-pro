<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\DeleteCatalogItem;
use App\Actions\Catalog\SaveCommonFault;
use App\Actions\Catalog\ToggleCatalogItem;
use App\Http\Concerns\FiltersCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\SaveCommonFaultRequest;
use App\Http\Requests\Catalog\ToggleCatalogItemRequest;
use App\Models\CommonFault;
use App\Models\DeviceType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Equipos > Fallas frecuentes (settings.workshop). Filter "type"
 * accepts a type id or "general" (the ones for every type).
 */
class CommonFaultController extends Controller
{
    use FiltersCatalog;

    private const PER_PAGE = 20;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CommonFault::class);

        $type = $request->query('type');
        $filters = [
            ...$this->baseFilters($request),
            'type' => $type === 'general' ? 'general' : $this->intFilter($request, 'type'),
        ];

        $faults = CommonFault::query()
            ->with('type:id,name')
            ->when($filters['q'] !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($filters['q'], '\\%_').'%'))
            ->when($filters['status'], fn ($query, string $status) => $query->where('is_active', $status === 'active'))
            ->when($filters['type'] === 'general', fn ($query) => $query->whereNull('device_type_id'))
            ->when(is_int($filters['type']), fn ($query) => $query->where('device_type_id', $filters['type']))
            ->ordered()
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (CommonFault $fault) => [
                'id' => $fault->id,
                'name' => $fault->name,
                'device_type_id' => $fault->device_type_id,
                'type' => $fault->type?->name,
                'sort_order' => $fault->sort_order,
                'is_active' => $fault->is_active,
                'in_use' => $fault->isInUse(),
            ]);

        return Inertia::render('settings/catalog/Faults', [
            'faults' => $faults,
            'filters' => $filters,
            'types' => DeviceType::query()->ordered()->get(['id', 'name', 'is_active']),
        ]);
    }

    public function store(SaveCommonFaultRequest $request, SaveCommonFault $save): RedirectResponse
    {
        $save->handle(null, $request->faultData());

        return to_route('catalog.faults.index')->with('success', __('catalog.flash.fault_created'));
    }

    public function update(SaveCommonFaultRequest $request, CommonFault $commonFault, SaveCommonFault $save): RedirectResponse
    {
        $save->handle($commonFault, $request->faultData());

        return back()->with('success', __('catalog.flash.fault_updated'));
    }

    public function toggle(ToggleCatalogItemRequest $request, CommonFault $commonFault, ToggleCatalogItem $toggle): RedirectResponse
    {
        $this->authorize('update', $commonFault);

        $toggle->handle($commonFault, $request->boolean('is_active'));

        return back()->with('success', __($request->boolean('is_active') ? 'catalog.flash.fault_activated' : 'catalog.flash.fault_deactivated'));
    }

    public function destroy(CommonFault $commonFault, DeleteCatalogItem $delete): RedirectResponse
    {
        $this->authorize('delete', $commonFault);

        return back()->with('success', $delete->handle($commonFault)
            ? __('catalog.flash.fault_deleted')
            : __('catalog.flash.fault_in_use'));
    }
}
