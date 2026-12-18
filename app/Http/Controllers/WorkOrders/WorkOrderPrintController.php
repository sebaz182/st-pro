<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\WorkOrders\RenderWorkOrderLabel;
use App\Http\Controllers\Controller;
use App\Models\WorkOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thermal label of the device: one label per print, generated on the fly
 * (HTML to print from the browser, or ?format=pdf).
 */
class WorkOrderPrintController extends Controller
{
    public function label(Request $request, WorkOrder $workOrder, RenderWorkOrderLabel $label): Response
    {
        $this->authorize('view', $workOrder);

        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private'];

        if ($request->query('format') === 'pdf') {
            return response($label->pdf($workOrder), 200, [
                ...$headers,
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.Str::ascii($workOrder->code).'-etiqueta.pdf"',
            ]);
        }

        return response($label->html($workOrder), 200, [...$headers, 'Content-Type' => 'text/html; charset=UTF-8']);
    }
}
