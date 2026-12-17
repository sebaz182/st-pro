<?php

namespace App\Actions\Catalog;

use App\Models\CommonFault;

class SaveCommonFault
{
    /**
     * @param  array<string, mixed>  $data  name, device_type_id (null: general), sort_order, is_active
     */
    public function handle(?CommonFault $fault, array $data): CommonFault
    {
        $fault ??= new CommonFault;
        $fault->fill($data)->save();

        return $fault;
    }
}
