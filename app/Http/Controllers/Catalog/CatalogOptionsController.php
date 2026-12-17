<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\BuildCatalogOptions;
use App\Actions\Catalog\FindOrCreateDeviceBrand;
use App\Actions\Catalog\FindOrCreateDeviceModel;
use App\Http\Concerns\FiltersCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\QuickStoreCatalogRequest;
use App\Models\DeviceBrand;
use App\Models\DeviceType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON for the selectors of the device form and the intake, and the on the
 * fly creation of brands and models (never stops the counter).
 */
class CatalogOptionsController extends Controller
{
    use FiltersCatalog;

    /**
     * Types, brands, and (with ?brand= and ?type=) the models of that pair;
     * (with ?type=) the quick faults of the type.
     */
    public function options(Request $request, BuildCatalogOptions $build): JsonResponse
    {
        $this->authorize('options', DeviceType::class);

        return response()->json($build->handle(
            $this->intFilter($request, 'brand'),
            $this->intFilter($request, 'type'),
        ));
    }

    public function quickBrand(QuickStoreCatalogRequest $request, FindOrCreateDeviceBrand $find): JsonResponse
    {
        $brand = $find->handle($request->validated('name'));

        return response()->json([
            'brand' => ['id' => $brand->id, 'name' => $brand->name],
            'created' => $brand->wasRecentlyCreated,
        ], $brand->wasRecentlyCreated ? 201 : 200);
    }

    public function quickModel(QuickStoreCatalogRequest $request, FindOrCreateDeviceModel $find): JsonResponse
    {
        $model = $find->handle(
            DeviceBrand::query()->findOrFail($request->validated('device_brand_id')),
            DeviceType::query()->findOrFail($request->validated('device_type_id')),
            $request->validated('name'),
        );

        return response()->json([
            'model' => [
                'id' => $model->id,
                'name' => $model->name,
                'device_brand_id' => $model->device_brand_id,
                'device_type_id' => $model->device_type_id,
            ],
            'created' => $model->wasRecentlyCreated,
        ], $model->wasRecentlyCreated ? 201 : 200);
    }
}
