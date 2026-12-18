<?php

namespace App\Http\Controllers\WorkOrders;

use App\Http\Concerns\PresentsActivity;
use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/**
 * Change history of a work order (and of its notes), from the activity log.
 */
class WorkOrderHistoryController extends Controller
{
    use PresentsActivity;

    private const PER_PAGE = 20;

    public function __invoke(WorkOrder $workOrder): Response
    {
        $this->authorize('history', $workOrder);

        $noteIds = $workOrder->notes()->withTrashed()->pluck('id');
        $orderType = $workOrder->getMorphClass();
        $noteType = (new WorkOrderNote)->getMorphClass();
        $quoteType = (new Quote)->getMorphClass();

        $activities = Activity::query()
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $o) => $o->where('subject_type', $orderType)->where('subject_id', $workOrder->id))
                ->orWhere(fn (Builder $n) => $n->where('subject_type', $noteType)->whereIn('subject_id', $noteIds))
                ->orWhere(fn (Builder $c) => $c->where('subject_type', $quoteType)->where('properties->work_order_id', $workOrder->id)))
            ->with('causer:id,name')
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Activity $activity) => $this->presentActivity(
                $activity,
                match ($activity->subject_type) {
                    $noteType => 'work_order_note',
                    $quoteType => 'quote',
                    default => 'work_order',
                },
            ));

        return Inertia::render('work-orders/History', [
            'work_order' => ['id' => $workOrder->id, 'code' => $workOrder->code, 'url' => route('work-orders.show', $workOrder)],
            'activities' => $activities,
        ]);
    }
}
