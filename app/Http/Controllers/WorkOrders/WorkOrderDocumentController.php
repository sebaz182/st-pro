<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\WorkOrders\RegenerateIntakeReceipt;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the stored documents (private disk, only through the Policy) and
 * regenerates the intake receipt. The SHA-256 is checked on every read: an
 * altered file is not served.
 */
class WorkOrderDocumentController extends Controller
{
    public function show(Request $request, WorkOrder $workOrder, Document $document): Response
    {
        $this->authorize('view', $document);

        $disk = Storage::disk('local');
        $contents = $disk->exists($document->path) ? $disk->get($document->path) : null;

        if (! is_string($contents) || ! hash_equals($document->sha256, hash('sha256', $contents))) {
            Log::critical('Documento ausente o alterado: no se sirve.', ['document_id' => $document->id]);

            abort(404);
        }

        $name = Str::ascii($workOrder->code.'-'.$document->type->value).'.pdf';

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'Content-Length' => (string) strlen($contents),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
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
