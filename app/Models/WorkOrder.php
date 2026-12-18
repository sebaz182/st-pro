<?php

namespace App\Models;

use App\Enums\ActivityLog;
use App\Models\Concerns\HasAuditColumns;
use App\Support\AppSettings;
use Database\Factories\WorkOrderFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Work order (docs/modulos/ordenes-de-trabajo.md 2.2). Has soft deletes but no
 * delete route: a work order with an error is cancelled, not deleted.
 *
 * status, outcome, diagnosis_fee and the public token / pickup code are NOT
 * mass assignable: only the actions set them.
 */
class WorkOrder extends Model
{
    /** @use HasFactory<WorkOrderFactory> */
    use HasAuditColumns, HasFactory, LogsActivity, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'client_id',
        'device_id',
        'technician_id',
        'brought_by_name',
        'brought_by_phone',
        'problem_description',
        'reported_faults',
        'intake_checklist',
        'accessories',
        'accessories_other',
        'physical_condition',
        'data_backup_authorized',
        'device_password',
        'device_password_type',
        'diagnosis_fee_note',
        'diagnosis',
        'estimated_delivery_on',
        'work_performed',
        'notify_client',
    ];

    /** @var list<string> */
    protected $hidden = ['device_password', 'pickup_code', 'public_token', 'public_token_hash'];

    /**
     * Enum casts (status, outcome, device_password_type) are added with the enums.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status_changed_at' => 'datetime',
            'received_at' => 'datetime',
            'reported_faults' => 'array',
            'intake_checklist' => 'array',
            'accessories' => 'array',
            'data_backup_authorized' => 'boolean',
            'device_password' => 'encrypted',
            'device_password_erased_at' => 'datetime',
            'diagnosis_fee' => 'decimal:2',
            'diagnosed_at' => 'datetime',
            'estimated_delivery_on' => 'date',
            'ready_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'notify_client' => 'boolean',
            'pickup_code' => 'encrypted',
            'public_token' => 'encrypted',
            'public_token_created_at' => 'datetime',
        ];
    }

    /**
     * Route key: the visible number (OT-000123 is shown, /ot/123 is routed).
     */
    public function getRouteKeyName(): string
    {
        return 'number';
    }

    /**
     * "OT-000123": configured prefix plus the number with 6 digits.
     *
     * @return Attribute<string, never>
     */
    protected function code(): Attribute
    {
        return Attribute::get(fn () => (string) AppSettings::instance()->get('numbering.work_order_prefix', 'OT-')
            .str_pad((string) $this->number, 6, '0', STR_PAD_LEFT));
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    /** @return BelongsTo<User, $this> */
    public function diagnosedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diagnosed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return HasMany<WorkOrderStatusChange, $this> */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(WorkOrderStatusChange::class)->orderBy('id');
    }

    /** @return HasMany<WorkOrderNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(WorkOrderNote::class);
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Never the password, the pickup code or the public token.
        return LogOptions::defaults()
            ->useLogName(ActivityLog::Workshop->value)
            ->logOnly([
                'number', 'client_id', 'device_id', 'technician_id', 'status', 'outcome',
                'brought_by_name', 'brought_by_phone', 'problem_description', 'reported_faults',
                'intake_checklist', 'accessories', 'accessories_other', 'physical_condition',
                'data_backup_authorized', 'device_password_type', 'diagnosis_fee', 'diagnosis_fee_note',
                'diagnosis', 'estimated_delivery_on', 'work_performed', 'cancel_reason', 'notify_client',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
