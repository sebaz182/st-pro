<?php

namespace App\Actions\Catalog;

use App\Models\CommonFault;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;

class ToggleCatalogItem
{
    public function handle(DeviceType|DeviceBrand|DeviceModel|CommonFault $item, bool $active): void
    {
        $item->update(['is_active' => $active]);
    }
}
