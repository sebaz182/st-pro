<?php

namespace App\Actions\WorkOrders;

use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderNote;

/**
 * Creates (or edits, with $note) an internal note. Allowed on any work order,
 * also the final ones. Notes never go to the client.
 */
class SaveWorkOrderNote
{
    public function handle(User $actor, WorkOrder $order, string $body, ?WorkOrderNote $note = null): WorkOrderNote
    {
        $body = trim($body);

        if ($note === null) {
            return WorkOrderNote::query()->create(['work_order_id' => $order->id, 'body' => $body]);
        }

        $note->update(['body' => $body]);

        return $note;
    }
}
