<?php

namespace App\Models;

use App\Enums\ActivityLog;
use App\Models\Concerns\HasAuditColumns;
use Database\Factories\DeviceTypeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Type of device with its accessories and intake checklist (docs/proyecto.md
 * section 6). It is configuration: in use it is deactivated, never deleted.
 */
class DeviceType extends Model
{
    /** @use HasFactory<DeviceTypeFactory> */
    use HasAuditColumns, HasFactory, LogsActivity;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'accessory_options',
        'intake_checklist',
        'requires_imei',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'accessory_options' => 'array',
            'intake_checklist' => 'array',
            'requires_imei' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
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

    /** @return HasMany<DeviceModel, $this> */
    public function models(): HasMany
    {
        return $this->hasMany(DeviceModel::class);
    }

    /** @return HasMany<Device, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /** @return HasMany<CommonFault, $this> */
    public function commonFaults(): HasMany
    {
        return $this->hasMany(CommonFault::class);
    }

    /**
     * Used by a device (also a deleted one), a model or a fault: it is
     * deactivated, never deleted.
     */
    public function isInUse(): bool
    {
        return $this->devices()->withTrashed()->exists()
            || $this->models()->exists()
            || $this->commonFaults()->exists();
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
