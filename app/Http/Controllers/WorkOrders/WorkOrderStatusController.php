<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\WorkOrders\CancelWorkOrder;
use App\Actions\WorkOrders\MarkWorkOrderReady;
use App\Actions\WorkOrders\PauseWorkOrder;
use App\Actions\WorkOrders\ResumeWorkOrder;
use App\Actions\WorkOrders\StartDiagnosis;
use App\Actions\WorkOrders\WithdrawWorkOrder;
use App\Enums\WorkOrderOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkOrders\CancelWorkOrderRequest;
use App\Http\Requests\WorkOrders\MarkWorkOrderReadyRequest;
use App\Http\Requests\WorkOrders\PauseWorkOrderRequest;
use App\Http\Requests\WorkOrders\WithdrawWorkOrderRequest;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * State changes of a work order. Each one is an action that locks the work
 * order and answers 409 (or back with a message) if it is not in the state the
 * screen showed.
 */
class WorkOrderStatusController extends Controller
{
    public function startDiagnosis(Request $request, WorkOrder $workOrder, StartDiagnosis $action): RedirectResponse
    {
        $this->authorize('diagnose', $workOrder);

        $action->handle($request->user(), $workOrder);

        return back()->with('success', __('work_orders.flash.diagnosis_started'));
    }

    public function ready(MarkWorkOrderReadyRequest $request, WorkOrder $workOrder, MarkWorkOrderReady $action): RedirectResponse
    {
        $action->handle(
            $request->user(),
            $workOrder,
            WorkOrderOutcome::from($request->validated('outcome')),
            $request->validated('work_performed'),
        );

        return back()->with('success', __('work_orders.flash.ready'));
    }

    public function pause(PauseWorkOrderRequest $request, WorkOrder $workOrder, PauseWorkOrder $action): RedirectResponse
    {
        $action->handle($request->user(), $workOrder, $request->validated('reason'));

        return back()->with('success', __('work_orders.flash.paused'));
    }

    public function resume(Request $request, WorkOrder $workOrder, ResumeWorkOrder $action): RedirectResponse
    {
        $this->authorize('diagnose', $workOrder);

        $action->handle($request->user(), $workOrder);

        return back()->with('success', __('work_orders.flash.resumed'));
    }

    public function withdraw(WithdrawWorkOrderRequest $request, WorkOrder $workOrder, WithdrawWorkOrder $action): RedirectResponse
    {
        $action->handle($request->user(), $workOrder, $request->validated('reason'));

        return back()->with('success', __('work_orders.flash.withdrawn'));
    }

    public function cancel(CancelWorkOrderRequest $request, WorkOrder $workOrder, CancelWorkOrder $action): RedirectResponse
    {
        $action->handle($request->user(), $workOrder, $request->validated('reason'));

        return back()->with('success', __('work_orders.flash.cancelled'));
    }
}
