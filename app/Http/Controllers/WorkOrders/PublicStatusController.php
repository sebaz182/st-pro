<?php

namespace App\Http\Controllers\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\WorkOrder;
use App\Support\PublicToken;
use App\Support\WorkOrderPublicStatus;
use Illuminate\Http\Response;

/**
 * Public status page (docs/modulos/ordenes-de-trabajo.md 8.2): Blade without
 * Inertia nor JS, read only. An invalid token, a cancelled or deleted work
 * order get the very same 404, so the link cannot be used to probe numbers.
 */
class PublicStatusController extends Controller
{
    public function show(string $token): Response
    {
        $order = PublicToken::isWellFormed($token)
            ? WorkOrder::query()->where('public_token_hash', PublicToken::hash($token))->first()
            : null;

        if ($order === null || $order->status === WorkOrderStatus::Cancelled) {
            return $this->respond('public.not-found', [], 404);
        }

        return $this->respond('public.status', WorkOrderPublicStatus::for($order), 200);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function respond(string $view, array $data, int $status): Response
    {
        return response()->view($view, $data, $status)->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
