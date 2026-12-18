<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\WorkOrders\SaveDiagnosis;
use App\Actions\WorkOrders\UpdateEstimatedDelivery;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkOrders\SaveDiagnosisRequest;
use App\Http\Requests\WorkOrders\UpdateEstimatedDeliveryRequest;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;

class WorkOrderDiagnosisController extends Controller
{
    public function diagnosis(SaveDiagnosisRequest $request, WorkOrder $workOrder, SaveDiagnosis $action): RedirectResponse
    {
        $action->handle($request->user(), $workOrder, $request->validated('diagnosis'), $request->validated('estimated_delivery_on'));

        return back()->with('success', __('work_orders.flash.diagnosis_saved'));
    }

    public function estimatedDelivery(UpdateEstimatedDeliveryRequest $request, WorkOrder $workOrder, UpdateEstimatedDelivery $action): RedirectResponse
    {
        $action->handle($request->user(), $workOrder, $request->validated('estimated_delivery_on'));

        return back()->with('success', __('work_orders.flash.estimated_delivery_saved'));
    }
}
