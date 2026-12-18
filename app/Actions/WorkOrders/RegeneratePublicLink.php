<?php

namespace App\Actions\WorkOrders;

use App\Enums\ActivityEvent;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\PublicToken;
use App\Support\SecurityActivity;
use Illuminate\Support\Facades\DB;

/**
 * New token for the public link: the one on the printed QR stops working. The
 * log records the event, never the token.
 */
class RegeneratePublicLink
{
    public function handle(User $actor, WorkOrder $order): WorkOrder
    {
        return DB::transaction(function () use ($actor, $order) {
            $token = PublicToken::generate();

            $order->forceFill([
                'public_token' => $token['token'],
                'public_token_hash' => $token['hash'],
                'public_token_created_at' => now(),
            ])->save();

            SecurityActivity::log(ActivityEvent::PublicLinkRegenerated, $order, [], $actor);

            return $order;
        });
    }
}
