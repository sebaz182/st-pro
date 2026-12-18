<?php

namespace App\Actions\WorkOrders;

use App\Enums\WorkOrderOutcome;
use App\Enums\WorkOrderStatus;
use App\Exceptions\StaleWorkOrderException;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderStatusChange;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The only place where a work order changes state (docs 4.4): transaction,
 * lockForUpdate of the work order, check that the current state is one the
 * action accepts (otherwise StaleWorkOrderException), change of status,
 * outcome and status_changed_at, a row in work_order_status_changes and the
 * "updated" entry of the workshop log (with the old and new status).
 *
 * Internal piece of the actions of the work orders, not a layer of its own.
 */
class WorkOrderTransition
{
    /**
     * @param  list<WorkOrderStatus>  $allowedFrom  states the action accepts
     * @param  array<string, mixed>|Closure(WorkOrder): array<string, mixed>  $changes  other columns to set together with the state (a closure gets the locked work order)
     * @param  Closure(WorkOrder): void|null  $guard  extra checks on the locked work order (throw ValidationException)
     */
    public function handle(
        WorkOrder $order,
        array $allowedFrom,
        WorkOrderStatus $to,
        ?User $actor,
        array|Closure $changes = [],
        ?WorkOrderOutcome $outcome = null,
        ?string $reason = null,
        ?Closure $guard = null,
    ): WorkOrder {
        return DB::transaction(function () use ($order, $allowedFrom, $to, $actor, $changes, $outcome, $reason, $guard) {
            $locked = WorkOrder::query()->with('client')->lockForUpdate()->findOrFail($order->id);

            if (! in_array($locked->status, $allowedFrom, true)) {
                throw new StaleWorkOrderException;
            }

            if (! $locked->status->canTransitionTo($to)) {
                throw new LogicException("Transición no permitida: {$locked->status->value} a {$to->value}");
            }

            self::ensureClientExists($locked);

            if ($guard !== null) {
                $guard($locked);
            }

            $from = $locked->status;
            $locked->forceFill([
                ...($changes instanceof Closure ? $changes($locked) : $changes),
                'status' => $to,
                'outcome' => $outcome,
                'status_changed_at' => now(),
            ])->save();

            WorkOrderStatusChange::query()->create([
                'work_order_id' => $locked->id,
                'from_status' => $from->value,
                'to_status' => $to->value,
                'outcome' => $outcome?->value,
                'reason' => $reason,
                'changed_by' => $actor?->id,
            ]);

            return $locked;
        });
    }

    /**
     * Locked fresh copy of the work order for actions that do not change its
     * state. With $allowed, a state outside the list is a stale screen (409);
     * without it the work order only has to be open (422). Call it inside a transaction.
     *
     * @param  list<WorkOrderStatus>|null  $allowed
     */
    public static function lock(WorkOrder $order, ?array $allowed = null, bool $clientMustExist = true): WorkOrder
    {
        $locked = WorkOrder::query()->with('client')->lockForUpdate()->findOrFail($order->id);

        if ($allowed !== null && ! in_array($locked->status, $allowed, true)) {
            throw new StaleWorkOrderException;
        }

        if ($allowed === null && ! $locked->isOpen()) {
            throw ValidationException::withMessages(['work_order' => __('work_orders.errors.closed')]);
        }

        if ($clientMustExist) {
            self::ensureClientExists($locked);
        }

        return $locked;
    }

    /**
     * A work order of a deleted client is read only (docs 4.4).
     */
    public static function ensureClientExists(WorkOrder $order): void
    {
        if ($order->client?->trashed()) {
            throw ValidationException::withMessages(['work_order' => __('work_orders.errors.client_deleted')]);
        }
    }
}
