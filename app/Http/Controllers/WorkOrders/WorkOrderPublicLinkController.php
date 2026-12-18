<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\WorkOrders\RegeneratePublicLink;
use App\Http\Controllers\Controller;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * New public link: the QR already printed stops working.
 */
class WorkOrderPublicLinkController extends Controller
{
    public function regenerate(Request $request, WorkOrder $workOrder, RegeneratePublicLink $action): RedirectResponse
    {
        $this->authorize('update', $workOrder);

        $action->handle($request->user(), $workOrder);

        return to_route('work-orders.show', $workOrder)->with('success', __('work_orders.flash.link_regenerated'));
    }
}
