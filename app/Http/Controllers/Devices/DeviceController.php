<?php

namespace App\Http\Controllers\Devices;

use App\Actions\Catalog\BuildCatalogOptions;
use App\Actions\Devices\CreateDevice;
use App\Actions\Devices\UpdateDevice;
use App\Actions\WorkOrders\BuildWorkOrdersTab;
use App\Http\Controllers\Controller;
use App\Http\Requests\Devices\StoreDeviceRequest;
use App\Http\Requests\Devices\UpdateDeviceRequest;
use App\Models\Client;
use App\Models\Device;
use App\Models\DeviceType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Devices of the clients (docs/proyecto.md section 6). Permissions are the
 * ones of the work orders (DevicePolicy). No delete route: a device with
 * history is never removed.
 */
class DeviceController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Device::class);

        $q = $request->query('q');
        $type = $request->query('type');
        $filters = [
            'q' => is_string($q) ? mb_substr(trim($q), 0, 100) : '',
            'type' => is_string($type) && ctype_digit($type) && $type !== '' ? (int) $type : null,
        ];

        $devices = Device::query()
            ->with([
                'type:id,name,requires_imei',
                'brand:id,name',
                'deviceModel:id,name',
                'client' => fn ($query) => $query->withTrashed()->select('id', 'name'),
            ])
            ->when($filters['q'] !== '', fn ($query) => $query->search($filters['q']))
            ->when($filters['type'], fn ($query, int $id) => $query->where('device_type_id', $id))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Device $device) => [
                'id' => $device->id,
                'name' => $device->name,
                'type' => $device->type?->name,
                'variant' => $device->variant,
                'serial_label' => $this->serialLabel($device->type),
                'serial_number' => $device->serial_number,
                'client' => $device->client?->name,
                'created_at' => $device->created_at?->toIso8601String(),
            ]);

        return Inertia::render('devices/Index', [
            'devices' => $devices,
            'filters' => $filters,
            'types' => DeviceType::query()->ordered()->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, Device $device, BuildWorkOrdersTab $workOrdersTab): Response
    {
        $this->authorize('view', $device);

        $actor = $request->user();
        $device->load([
            'type:id,name,requires_imei',
            'brand:id,name',
            'deviceModel:id,name',
            'client' => fn ($query) => $query->withTrashed()->select('id', 'name', 'mobile_phone', 'deleted_at'),
            'creator:id,name',
            'updater:id,name',
        ]);

        $canViewClient = $actor->can('view', Client::class);

        return Inertia::render('devices/Show', [
            'device' => [
                'id' => $device->id,
                'name' => $device->name,
                'type' => $device->type?->name,
                'brand' => $device->brand?->name,
                'model' => $device->deviceModel?->name,
                'variant' => $device->variant,
                'serial_label' => $this->serialLabel($device->type),
                'serial_number' => $device->serial_number,
                'requires_imei' => (bool) $device->type?->requires_imei,
                'notes' => $device->notes,
                'created_at' => $device->created_at?->toIso8601String(),
                'updated_at' => $device->updated_at?->toIso8601String(),
                'created_by' => $device->creator?->name,
                'updated_by' => $device->updater?->name,
            ],
            // With clients.view: link to the card. Without it (the technician): name and mobile only.
            'client' => [
                'id' => $canViewClient ? $device->client?->id : null,
                'name' => $device->client?->name,
                'mobile_phone' => $device->client?->mobile_phone,
                'deleted' => (bool) $device->client?->trashed(),
                'url' => $canViewClient && $device->client && ! $device->client->trashed() ? route('clients.show', $device->client) : null,
            ],
            'work_orders' => $workOrdersTab->handle($device->workOrders(), $actor, route('work-orders.create', ['client' => $device->client_id, 'device' => $device->id])),
            'can' => [
                'update' => $actor->can('update', Device::class),
            ],
        ]);
    }

    public function create(Client $client, BuildCatalogOptions $options): Response
    {
        $this->authorize('create', Device::class);

        return Inertia::render('devices/Create', [
            'client' => ['id' => $client->id, 'name' => $client->name],
            'options' => $options->handle(),
            'duplicates' => session('duplicates', []),
        ]);
    }

    public function store(StoreDeviceRequest $request, Client $client, CreateDevice $createDevice): RedirectResponse
    {
        $createDevice->handle($request->deviceData());

        return to_route('clients.show', $client)->with('success', __('devices.flash.created'));
    }

    public function edit(Device $device, BuildCatalogOptions $options): Response
    {
        $this->authorize('update', $device);

        $device->load(['type:id,name,requires_imei', 'brand:id,name', 'deviceModel:id,name', 'client' => fn ($query) => $query->withTrashed()->select('id', 'name')]);

        return Inertia::render('devices/Edit', [
            'device' => [
                'id' => $device->id,
                'client' => ['id' => $device->client?->id, 'name' => $device->client?->name],
                'device_type_id' => $device->device_type_id,
                'device_brand_id' => $device->device_brand_id,
                'device_model_id' => $device->device_model_id,
                // Names of what the device has now, even if it was deactivated since (not in the selectors).
                'type' => $device->type?->name,
                'brand' => $device->brand?->name,
                'model' => $device->deviceModel?->name,
                'variant' => $device->variant,
                'serial_number' => $device->serial_number,
                'imei_unavailable' => (bool) $device->type?->requires_imei && $device->serial_number === null,
                'notes' => $device->notes,
            ],
            'options' => $options->handle($device->device_brand_id, $device->device_type_id),
            'duplicates' => session('duplicates', []),
        ]);
    }

    public function update(UpdateDeviceRequest $request, Device $device, UpdateDevice $updateDevice): RedirectResponse
    {
        $updateDevice->handle($device, $request->deviceData());

        return to_route('devices.show', $device)->with('success', __('devices.flash.updated'));
    }

    private function serialLabel(?DeviceType $type): string
    {
        return __($type?->requires_imei ? 'devices.attributes.imei' : 'devices.attributes.serial_number');
    }
}
