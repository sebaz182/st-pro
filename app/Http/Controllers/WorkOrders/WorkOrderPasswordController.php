<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\WorkOrders\RevealDevicePassword;
use App\Http\Controllers\Controller;
use App\Models\WorkOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The only way out of the device password (and every read is logged).
 */
class WorkOrderPasswordController extends Controller
{
    public function reveal(Request $request, WorkOrder $workOrder, RevealDevicePassword $action): JsonResponse
    {
        $this->authorize('viewPassword', $workOrder);

        $password = $action->handle($request->user(), $workOrder);

        abort_if($password === null, 404, __('work_orders.errors.no_password'));

        return response()->json($password)->header('Cache-Control', 'no-store, private');
    }
}
