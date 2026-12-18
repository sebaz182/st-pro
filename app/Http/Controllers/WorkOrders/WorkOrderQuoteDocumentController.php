<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\Quotes\RenderQuotePreview;
use App\Http\Concerns\ServesDocuments;
use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF of a quote (docs/modulos/presupuestos.md 8.3 and 10): the preview of a
 * draft (made on the fly, marked "BORRADOR", never stored) and the stored
 * document of a sent one (private disk, SHA-256 checked on every read).
 */
class WorkOrderQuoteDocumentController extends Controller
{
    use ServesDocuments;

    public function preview(Request $request, WorkOrder $workOrder, Quote $quote, RenderQuotePreview $action): Response|RedirectResponse
    {
        $this->authorize('update', $quote);

        if (! $quote->isDraft()) {
            return to_route('work-orders.quotes.pdf', [$workOrder, $quote]);
        }

        $pdf = $action->handle($quote);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="borrador-'.$workOrder->code.'.pdf"',
            'Content-Length' => (string) strlen($pdf),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function pdf(Request $request, WorkOrder $workOrder, Quote $quote): Response
    {
        $this->authorize('view', $quote);

        $document = $quote->isDraft() ? null : $quote->latestDocument();

        abort_if($document === null, 404);

        return $this->servePdf($request, $document, $quote->code !== null ? str_replace('/', '-', $quote->code) : 'presupuesto');
    }
}
