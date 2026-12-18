<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\WorkOrders\AssignWorkOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkOrders\AssignWorkOrderRequest;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;

class WorkOrderAssignmentController extends Controller
{
    public function store(AssignWorkOrderRequest $request, WorkOrder $workOrder, AssignWorkOrder $action): RedirectResponse
    {
        $action->handle($request->user(), $workOrder, $request->technicianId());

        return back()->with('success', __('work_orders.flash.assigned'));
    }
}
