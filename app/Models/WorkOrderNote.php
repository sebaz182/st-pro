<?php

namespace App\Models;

use App\Enums\ActivityLog;
use App\Models\Concerns\HasAuditColumns;
use Database\Factories\WorkOrderNoteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Internal note of a work order. Never shown to the client.
 */
class WorkOrderNote extends Model
{
    /** @use HasFactory<WorkOrderNoteFactory> */
    use HasAuditColumns, HasFactory, LogsActivity, SoftDeletes;

    /** @var list<string> */
    protected $fillable = ['work_order_id', 'body'];

    /** @return BelongsTo<WorkOrder, $this> */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(ActivityLog::Workshop->value)
            ->logOnly(['work_order_id', 'body'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
