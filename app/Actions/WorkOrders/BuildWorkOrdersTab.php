<?php

namespace App\Actions\WorkOrders;

use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Data of the "Work orders" tab of the card of a client or a device: the
 * latest ones with their state and a link, plus the total.
 */
class BuildWorkOrdersTab
{
    private const LIMIT = 25;

    /**
     * @param  HasMany<WorkOrder, *>  $relation  work orders of the client or the device
     * @return array{status: string, items: list<array<string, mixed>>, total: int, create_url: string|null}
     */
    public function handle(HasMany $relation, User $actor, ?string $createUrl): array
    {
        if (! $actor->can('viewAny', WorkOrder::class)) {
            return ['status' => 'ready', 'items' => [], 'total' => 0, 'create_url' => null];
        }

        $total = (clone $relation)->count();

        $items = (clone $relation)
            ->reorder()
            ->with(['device' => fn ($q) => $q->withTrashed()->with(['brand:id,name', 'deviceModel:id,name', 'type:id,name'])])
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (WorkOrder $order) => [
                'id' => $order->id,
                'number' => $order->number,
                'code' => $order->code,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'overdue' => $order->isOverdue(),
                'device' => $order->device?->name,
                'received_at' => $order->received_at?->toIso8601String(),
                'url' => route('work-orders.show', $order),
            ])
            ->all();

        return [
            'status' => 'ready',
            'items' => $items,
            'total' => $total,
            'create_url' => $actor->can('create', WorkOrder::class) ? $createUrl : null,
        ];
    }
}
