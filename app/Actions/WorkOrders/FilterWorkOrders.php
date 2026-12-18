<?php

namespace App\Actions\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Builder;

/**
 * Query of the work order list: quick tabs plus filters (search, technician,
 * "Mine", overdue, "quote expired", received between dates) and the sort. It expects the
 * filters already sanitized (the controller whitelists them).
 */
class FilterWorkOrders
{
    public const DEFAULT_TAB = 'open';

    /**
     * Tab => states (null = every state; "open" = all but delivered and cancelled).
     * "To diagnose" are the ones waiting for or in diagnosis.
     *
     * @return array<string, list<WorkOrderStatus>|null>
     */
    public static function tabs(): array
    {
        return [
            'open' => WorkOrderStatus::openCases(),
            'to_diagnose' => [WorkOrderStatus::Received, WorkOrderStatus::InDiagnosis],
            'awaiting_approval' => [WorkOrderStatus::AwaitingApproval],
            'in_repair' => [WorkOrderStatus::InRepair, WorkOrderStatus::WaitingParts],
            'ready' => [WorkOrderStatus::ReadyForPickup],
            'abandoned' => [WorkOrderStatus::Abandoned],
            'all' => null,
        ];
    }

    /**
     * @param  array{q?: string, tab?: string, technician_id?: int|null, mine?: bool, overdue?: bool, quote_expired?: bool, from?: string|null, to?: string|null, sort?: string, direction?: string}  $filters
     * @return Builder<WorkOrder>
     */
    public function handle(User $actor, array $filters): Builder
    {
        $term = (string) ($filters['q'] ?? '');
        $statuses = self::tabs()[$filters['tab'] ?? self::DEFAULT_TAB] ?? null;
        $sort = ($filters['sort'] ?? 'number') === 'received_at' ? 'received_at' : 'number';
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $query = WorkOrder::query()
            ->with([
                'client' => fn ($q) => $q->withTrashed()->select('id', 'name', 'mobile_phone', 'deleted_at'),
                'device' => fn ($q) => $q->withTrashed()->with(['type:id,name,requires_imei', 'brand:id,name', 'deviceModel:id,name']),
                'technician:id,name',
                'pendingQuote',
            ])
            ->when($statuses !== null, fn (Builder $q) => $q->whereIn('status', WorkOrderStatus::valuesOf($statuses ?? [])))
            ->when($term !== '', fn (Builder $q) => $q->search($term))
            ->when(($filters['technician_id'] ?? null) !== null, fn (Builder $q) => $q->where('technician_id', $filters['technician_id']))
            ->when(! empty($filters['mine']), fn (Builder $q) => $q->forTechnician($actor))
            ->when(! empty($filters['overdue']), fn (Builder $q) => $q->overdue())
            ->when(! empty($filters['quote_expired']), fn (Builder $q) => $q->withExpiredQuote())
            ->when(! empty($filters['from']), fn (Builder $q) => $q->where('received_at', '>=', BusinessClock::localDay($filters['from'])->utc()))
            ->when(! empty($filters['to']), fn (Builder $q) => $q->where('received_at', '<', BusinessClock::localDay($filters['to'])->addDay()->utc()));

        // An exact number goes first.
        $number = $term !== '' ? WorkOrder::numberFromTerm($term) : null;

        if ($number !== null) {
            $query->orderByRaw('number = ? desc', [$number]);
        }

        return $query->orderBy($sort, $direction)->orderBy('id', $direction);
    }
}
