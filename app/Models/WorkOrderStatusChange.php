<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the status timeline of a work order. Immutable: created by
 * WorkOrderTransition, never edited. No own activity log.
 */
class WorkOrderStatusChange extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['work_order_id', 'from_status', 'to_status', 'outcome', 'reason', 'changed_by'];

    /** @return BelongsTo<WorkOrder, $this> */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
