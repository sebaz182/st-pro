<?php

namespace App\Actions\Devices;

use App\Models\Device;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Devices that already have the same serial or IMEI (compared normalized), of
 * any client. Deleted devices do not count. When editing, the device itself is
 * excluded. Step 4 extends the warning with the previous work orders of each
 * device (see StoreDeviceRequest::knownSerialItem()).
 */
class FindDevicesWithSerial
{
    /**
     * @return Collection<int, Device>
     */
    public function handle(?string $serial, ?Device $ignoring = null): Collection
    {
        $normalized = Device::normalizeSerial($serial);

        if ($normalized === null) {
            return new Collection;
        }

        return Device::query()
            ->with([
                'type:id,name',
                'brand:id,name',
                'deviceModel:id,name',
                'client' => fn ($query) => $query->withTrashed()->select('id', 'name'),
            ])
            ->where('serial_normalized', $normalized)
            ->when($ignoring, fn (Builder $query, Device $device) => $query->whereKeyNot($device->getKey()))
            ->orderBy('id')
            ->limit(10)
            ->get();
    }
}
