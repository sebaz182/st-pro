<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\WorkOrders\ListClientDevices;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\WorkOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON for the intake selectors: clients by text (10 results) and the
 * devices of a client. Both need work_orders.create.
 */
class WorkOrderLookupController extends Controller
{
    public function clients(Request $request): JsonResponse
    {
        $this->authorize('create', WorkOrder::class);

        $q = $request->query('q');
        $term = is_string($q) ? mb_substr(trim($q), 0, 100) : '';

        $clients = mb_strlen($term) < 2
            ? collect()
            : Client::query()->search($term)->orderBy('name_normalized')->limit(10)
                ->get(['id', 'name', 'mobile_phone', 'email', 'document_type', 'document_number']);

        return response()->json(['clients' => $clients->map(fn (Client $client) => [
            'id' => $client->id,
            'name' => $client->name,
            'mobile_phone' => $client->mobile_phone,
            'email' => $client->email,
            'document' => $client->document_number === null ? null : trim($client->document_type?->label().' '.$client->document_number),
        ])->values()]);
    }

    public function devices(Request $request, ListClientDevices $list): JsonResponse
    {
        $this->authorize('create', WorkOrder::class);

        $id = $request->query('client');
        $client = is_string($id) && ctype_digit($id) && strlen($id) < 10 ? Client::query()->find((int) $id) : null;

        abort_if($client === null, 404);

        return response()->json(['devices' => $list->handle($client)]);
    }
}
