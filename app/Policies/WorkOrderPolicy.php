<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;

/**
 * Work orders (docs/modulos/ordenes-de-trabajo.md 6.3). Permissions only, and
 * work_orders.view is a requirement of every other ability. The state of the
 * work order (what can be done now) is checked by the actions and shown in
 * WorkOrder::availableActions().
 */
class WorkOrderPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::WorkOrdersView);
    }

    public function view(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->allows($actor, PermissionName::WorkOrdersCreate);
    }

    public function update(User $actor): bool
    {
        return $this->allows($actor, PermissionName::WorkOrdersUpdate);
    }

    public function assign(User $actor): bool
    {
        return $this->allows($actor, PermissionName::WorkOrdersAssign);
    }

    public function diagnose(User $actor): bool
    {
        return $this->allows($actor, PermissionName::WorkOrdersDiagnose);
    }

    public function decide(User $actor): bool
    {
        return $this->allows($actor, PermissionName::WorkOrdersDecide);
    }

    public function quote(User $actor): bool
    {
        return $this->allows($actor, PermissionName::WorkOrdersQuote);
    }

    public function cancel(User $actor): bool
    {
        return $this->allows($actor, PermissionName::WorkOrdersCancel);
    }

    public function viewPassword(User $actor): bool
    {
        return $this->allows($actor, PermissionName::WorkOrdersViewPassword);
    }

    public function history(User $actor): bool
    {
        return $this->allows($actor, PermissionName::WorkOrdersHistory);
    }

    private function allows(User $actor, PermissionName $permission): bool
    {
        return $actor->can(PermissionName::WorkOrdersView) && $actor->can($permission);
    }
}
