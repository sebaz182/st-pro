<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\DeleteCatalogItem;
use App\Actions\Catalog\SaveDeviceModel;
use App\Actions\Catalog\ToggleCatalogItem;
use App\Http\Concerns\FiltersCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\SaveDeviceModelRequest;
use App\Http\Requests\Catalog\ToggleCatalogItemRequest;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Equipos > Modelos (settings.workshop), filtered by brand and type.
 */
class DeviceModelController extends Controller
{
    use FiltersCatalog;

    private const PER_PAGE = 20;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', DeviceModel::class);

        $filters = [
            ...$this->baseFilters($request),
            'brand' => $this->intFilter($request, 'brand'),
            'type' => $this->intFilter($request, 'type'),
        ];

        $models = DeviceModel::query()
            ->with(['brand:id,name', 'type:id,name'])
            ->withExists(['devices as has_devices' => fn ($query) => $query->withTrashed()])
            ->when($filters['q'] !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($filters['q'], '\\%_').'%'))
            ->when($filters['status'], fn ($query, string $status) => $query->where('is_active', $status === 'active'))
            ->when($filters['brand'], fn ($query, int $brand) => $query->where('device_brand_id', $brand))
            ->when($filters['type'], fn ($query, int $type) => $query->where('device_type_id', $type))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (DeviceModel $model) => [
                'id' => $model->id,
                'name' => $model->name,
                'device_brand_id' => $model->device_brand_id,
                'brand' => $model->brand?->name,
                'device_type_id' => $model->device_type_id,
                'type' => $model->type?->name,
                'is_active' => $model->is_active,
                'in_use' => $model->has_devices,
            ]);

        return Inertia::render('settings/catalog/Models', [
            'models' => $models,
            'filters' => $filters,
            'brands' => DeviceBrand::query()->ordered()->get(['id', 'name', 'is_active']),
            'types' => DeviceType::query()->ordered()->get(['id', 'name', 'is_active']),
        ]);
    }

    public function store(SaveDeviceModelRequest $request, SaveDeviceModel $save): RedirectResponse
    {
        $save->handle(null, $request->validated());

        return to_route('catalog.models.index')->with('success', __('catalog.flash.model_created'));
    }

    public function update(SaveDeviceModelRequest $request, DeviceModel $deviceModel, SaveDeviceModel $save): RedirectResponse
    {
        $save->handle($deviceModel, $request->validated());

        return back()->with('success', __('catalog.flash.model_updated'));
    }

    public function toggle(ToggleCatalogItemRequest $request, DeviceModel $deviceModel, ToggleCatalogItem $toggle): RedirectResponse
    {
        $this->authorize('update', $deviceModel);

        $toggle->handle($deviceModel, $request->boolean('is_active'));

        return back()->with('success', __($request->boolean('is_active') ? 'catalog.flash.model_activated' : 'catalog.flash.model_deactivated'));
    }

    public function destroy(DeviceModel $deviceModel, DeleteCatalogItem $delete): RedirectResponse
    {
        $this->authorize('delete', $deviceModel);

        return back()->with('success', $delete->handle($deviceModel)
            ? __('catalog.flash.model_deleted')
            : __('catalog.flash.model_in_use'));
    }
}
