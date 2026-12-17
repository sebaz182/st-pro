<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\DeleteCatalogItem;
use App\Actions\Catalog\SaveDeviceBrand;
use App\Actions\Catalog\ToggleCatalogItem;
use App\Http\Concerns\FiltersCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\SaveDeviceBrandRequest;
use App\Http\Requests\Catalog\ToggleCatalogItemRequest;
use App\Models\DeviceBrand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Equipos > Marcas (settings.workshop).
 */
class DeviceBrandController extends Controller
{
    use FiltersCatalog;

    private const PER_PAGE = 20;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', DeviceBrand::class);

        $filters = $this->baseFilters($request);

        $brands = DeviceBrand::query()
            ->withExists(['models as has_models', 'devices as has_devices' => fn ($query) => $query->withTrashed()])
            ->withCount('models')
            ->when($filters['q'] !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($filters['q'], '\\%_').'%'))
            ->when($filters['status'], fn ($query, string $status) => $query->where('is_active', $status === 'active'))
            ->ordered()
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (DeviceBrand $brand) => [
                'id' => $brand->id,
                'name' => $brand->name,
                'is_active' => $brand->is_active,
                'models_count' => $brand->models_count,
                'in_use' => $brand->has_models || $brand->has_devices,
            ]);

        return Inertia::render('settings/catalog/Brands', [
            'brands' => $brands,
            'filters' => $filters,
        ]);
    }

    public function store(SaveDeviceBrandRequest $request, SaveDeviceBrand $save): RedirectResponse
    {
        $save->handle(null, $request->validated());

        return to_route('catalog.brands.index')->with('success', __('catalog.flash.brand_created'));
    }

    public function update(SaveDeviceBrandRequest $request, DeviceBrand $deviceBrand, SaveDeviceBrand $save): RedirectResponse
    {
        $save->handle($deviceBrand, $request->validated());

        return back()->with('success', __('catalog.flash.brand_updated'));
    }

    public function toggle(ToggleCatalogItemRequest $request, DeviceBrand $deviceBrand, ToggleCatalogItem $toggle): RedirectResponse
    {
        $this->authorize('update', $deviceBrand);

        $toggle->handle($deviceBrand, $request->boolean('is_active'));

        return back()->with('success', __($request->boolean('is_active') ? 'catalog.flash.brand_activated' : 'catalog.flash.brand_deactivated'));
    }

    public function destroy(DeviceBrand $deviceBrand, DeleteCatalogItem $delete): RedirectResponse
    {
        $this->authorize('delete', $deviceBrand);

        return back()->with('success', $delete->handle($deviceBrand)
            ? __('catalog.flash.brand_deleted')
            : __('catalog.flash.brand_in_use'));
    }
}
