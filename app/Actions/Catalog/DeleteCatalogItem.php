<?php

namespace App\Actions\Catalog;

use App\Models\CommonFault;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;

/**
 * An item in use is never deleted: it is deactivated instead (docs 6).
 */
class DeleteCatalogItem
{
    /**
     * @return bool true if it was deleted, false if it was only deactivated because it is in use
     */
    public function handle(DeviceType|DeviceBrand|DeviceModel|CommonFault $item): bool
    {
        if ($item->isInUse()) {
            $item->update(['is_active' => false]);

            return false;
        }

        $item->delete();

        return true;
    }
}
