<?php

namespace App\Models;

use App\Enums\ActivityLog;
use App\Models\Concerns\HasAuditColumns;
use Database\Factories\CommonFaultFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Quick text for the fault declared by the client. A null device_type_id means
 * it applies to every device type.
 */
class CommonFault extends Model
{
    /** @use HasFactory<CommonFaultFactory> */
    use HasAuditColumns, HasFactory, LogsActivity;

    /** @var list<string> */
    protected $fillable = ['name', 'device_type_id', 'sort_order', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Faults of the given type plus the general ones (device_type_id null).
     *
     * @param  Builder<self>  $query
     */
    public function scopeForType(Builder $query, int|DeviceType|null $typeId): void
    {
        $typeId = $typeId instanceof DeviceType ? $typeId->id : $typeId;

        $query->where(function (Builder $q) use ($typeId) {
            $q->whereNull('device_type_id');

            if ($typeId !== null) {
                $q->orWhere('device_type_id', $typeId);
            }
        });
    }

    /** @return BelongsTo<DeviceType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(DeviceType::class, 'device_type_id');
    }

    /**
     * Faults are not referenced from anywhere yet (the work order copies the
     * text), so they can always be deleted. Step 4 may change this.
     */
    public function isInUse(): bool
    {
        return false;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(ActivityLog::Settings->value)
            ->logOnly($this->fillable)
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
