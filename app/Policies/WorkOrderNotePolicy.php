<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;
use App\Models\WorkOrderNote;

/**
 * Internal notes: everybody with work_orders.update edits and deletes their
 * own; work_orders.notes_all also the ones of others. work_orders.view is
 * always required.
 */
class WorkOrderNotePolicy
{
    public function update(User $actor, WorkOrderNote $note): bool
    {
        return $this->manages($actor, $note);
    }

    public function delete(User $actor, WorkOrderNote $note): bool
    {
        return $this->manages($actor, $note);
    }

    private function manages(User $actor, WorkOrderNote $note): bool
    {
        if (! $actor->can(PermissionName::WorkOrdersView)) {
            return false;
        }

        return $actor->can(PermissionName::WorkOrdersNotesAll)
            || ($actor->can(PermissionName::WorkOrdersUpdate) && $note->created_by === $actor->id);
    }
}
