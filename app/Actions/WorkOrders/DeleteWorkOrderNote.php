<?php

namespace App\Actions\WorkOrders;

use App\Models\WorkOrderNote;

/**
 * Soft delete of an internal note (the log keeps who deleted it).
 */
class DeleteWorkOrderNote
{
    public function handle(WorkOrderNote $note): void
    {
        $note->delete();
    }
}
