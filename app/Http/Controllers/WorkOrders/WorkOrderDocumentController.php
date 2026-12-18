<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\WorkOrders\RegenerateIntakeReceipt;
use App\Http\Concerns\ServesDocuments;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the stored documents (private disk, only through the Policy) and
 * regenerates the intake receipt. The SHA-256 is checked on every read: an
 * altered file is not served.
 */
class WorkOrderDocumentController extends Controller
{
    use ServesDocuments;

    public function show(Request $request, WorkOrder $workOrder, Document $document): Response
    {
        $this->authorize('view', $document);

        return $this->servePdf($request, $document, $workOrder->code.'-'.$document->type->value);
    }

    public function regenerate(Request $request, WorkOrder $workOrder, RegenerateIntakeReceipt $action): RedirectResponse
    {
        $this->authorize('update', $workOrder);

        $document = $action->handle($request->user(), $workOrder);

        return to_route('work-orders.show', ['workOrder' => $workOrder, 'print' => 'intake'])
            ->with('success', __('work_orders.flash.receipt_regenerated'))
            ->with('document_id', $document->id);
    }
}
