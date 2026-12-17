<?php

namespace App\Models;

use App\Enums\ActivityLog;
use App\Models\Concerns\HasAuditColumns;
use App\Support\ClientNameNormalizer;
use Database\Factories\DeviceModelFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Model of a brand for a device type ("Galaxy A15" of Samsung, Celular).
 */
class DeviceModel extends Model
{
    /** @use HasFactory<DeviceModelFactory> */
    use HasAuditColumns, HasFactory, LogsActivity;

    /** @var list<string> */
    protected $fillable = ['device_brand_id', 'device_type_id', 'name', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            $model->name_normalized = ClientNameNormalizer::normalize($model->name);
        });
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
        $query->orderBy('name');
    }

    /** @return BelongsTo<DeviceBrand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(DeviceBrand::class, 'device_brand_id');
    }

    /** @return BelongsTo<DeviceType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(DeviceType::class, 'device_type_id');
    }

    /** @return HasMany<Device, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /**
     * Used by a device (also a deleted one): it is deactivated, never deleted.
     */
    public function isInUse(): bool
    {
        return $this->devices()->withTrashed()->exists();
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
