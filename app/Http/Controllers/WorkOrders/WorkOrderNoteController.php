<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\WorkOrders\DeleteWorkOrderNote;
use App\Actions\WorkOrders\SaveWorkOrderNote;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkOrders\SaveWorkOrderNoteRequest;
use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use Illuminate\Http\RedirectResponse;

/**
 * Internal notes. The routes scope the note to its work order (another
 * work order's note is a 404).
 */
class WorkOrderNoteController extends Controller
{
    public function store(SaveWorkOrderNoteRequest $request, WorkOrder $workOrder, SaveWorkOrderNote $action): RedirectResponse
    {
        $action->handle($request->user(), $workOrder, $request->validated('body'));

        return back()->with('success', __('work_orders.flash.note_saved'));
    }

    public function update(SaveWorkOrderNoteRequest $request, WorkOrder $workOrder, WorkOrderNote $note, SaveWorkOrderNote $action): RedirectResponse
    {
        $action->handle($request->user(), $workOrder, $request->validated('body'), $note);

        return back()->with('success', __('work_orders.flash.note_saved'));
    }

    public function destroy(WorkOrder $workOrder, WorkOrderNote $note, DeleteWorkOrderNote $action): RedirectResponse
    {
        $this->authorize('delete', $note);

        $action->handle($note);

        return back()->with('success', __('work_orders.flash.note_deleted'));
    }
}
