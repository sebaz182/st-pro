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
        $order = self::resolve($token);

        if ($order === null) {
            return self::respond('public.not-found', [], 404);
        }

        return self::respond('public.status', WorkOrderPublicStatus::for($order, $token), 200);
    }

    /**
     * The work order of a public token; null for a malformed or unknown token,
     * a cancelled or a deleted order (all the same 404).
     */
    public static function resolve(string $token): ?WorkOrder
    {
        $order = PublicToken::isWellFormed($token)
            ? WorkOrder::query()->where('public_token_hash', PublicToken::hash($token))->first()
            : null;

        return $order === null || $order->status === WorkOrderStatus::Cancelled ? null : $order;
    }

    /**
     * Public headers, plus the anti-clickjacking pair: the page holds the
     * "accept" button of a quote, so nobody may frame it.
     *
     * @param  array<string, mixed>  $data
     */
    public static function respond(string $view, array $data, int $status): Response
    {
        return response()->view($view, $data, $status)->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "frame-ancestors 'none'",
        ]);
    }
}
