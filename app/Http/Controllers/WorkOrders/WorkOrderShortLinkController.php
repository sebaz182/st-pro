<?php

namespace App\Http\Controllers\WorkOrders;

use App\Http\Controllers\Controller;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;

/**
 * Target of the internal QR (/ot/{number}). The permission comes first: whoever
 * cannot see work orders gets 403 whether the number exists or not, so the
 * route cannot be used to find out which numbers exist.
 */
class WorkOrderShortLinkController extends Controller
{
    public function __invoke(string $number): RedirectResponse
    {
        $this->authorize('viewAny', WorkOrder::class);

        $order = strlen($number) <= 9 ? WorkOrder::query()->where('number', (int) $number)->first() : null;

        abort_if($order === null, 404);

        return to_route('work-orders.show', $order);
    }
}
