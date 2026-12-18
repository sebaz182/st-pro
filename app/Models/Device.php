<?php

namespace App\Models;

use App\Enums\ActivityLog;
use App\Models\Concerns\HasAuditColumns;
use App\Support\ClientNameNormalizer;
use Database\Factories\DeviceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Device of a client (docs/proyecto.md section 6). serial_normalized is
 * derived on save and is NOT unique: the system warns, it does not block.
 */
class Device extends Model
{
    /** @use HasFactory<DeviceFactory> */
    use HasAuditColumns, HasFactory, LogsActivity, SoftDeletes;

    /**
     * Derived columns and audit columns are never mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'client_id',
        'device_type_id',
        'device_brand_id',
        'device_model_id',
        'variant',
        'serial_number',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $device) {
            $device->serial_normalized = self::normalizeSerial($device->serial_number);
        });
    }

    /**
     * Serial or IMEI as searched: uppercase, without spaces, dashes, dots or slashes.
     */
    public static function normalizeSerial(?string $serial): ?string
    {
        if (blank($serial)) {
            return null;
        }

        $clean = strtoupper((string) preg_replace('/[\s\-.\/\\\\]+/', '', $serial));

        return $clean === '' ? null : $clean;
    }

    /**
     * Display name for lists and the activity log: "Samsung Galaxy A15".
     *
     * @return Attribute<string, never>
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn () => trim(implode(' ', array_filter([
            $this->brand?->name,
            $this->deviceModel?->name,
        ]))) ?: ($this->type?->name ?? ''));
    }

    /**
     * Search by normalized serial (or IMEI), brand or model.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $like = fn (string $value) => '%'.addcslashes($value, '\\%_').'%';
        $serial = self::normalizeSerial($term);
        $name = ClientNameNormalizer::normalize($term);

        $query->where(function (Builder $q) use ($like, $serial, $name) {
            if ($serial !== null) {
                $q->orWhere('serial_normalized', 'like', $like($serial));
            }

            if ($name !== '') {
                $q->orWhereHas('brand', fn (Builder $b) => $b->where('name_normalized', 'like', $like($name)))
                    ->orWhereHas('deviceModel', fn (Builder $m) => $m->where('name_normalized', 'like', $like($name)))
                    ->orWhereHas('client', fn (Builder $c) => $c->withTrashed()->where('name_normalized', 'like', $like($name)));
            }
        });
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<DeviceType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(DeviceType::class, 'device_type_id');
    }

    /** @return BelongsTo<DeviceBrand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(DeviceBrand::class, 'device_brand_id');
    }

    /** @return BelongsTo<DeviceModel, $this> */
    public function deviceModel(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class, 'device_model_id');
    }

    /** @return HasMany<WorkOrder, $this> */
    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class)->latest('received_at');
    }

    public function getActivitylogOptions(): LogOptions
    {
        // serial_normalized is derived: logging it is noise.
        return LogOptions::defaults()
            ->useLogName(ActivityLog::Workshop->value)
            ->logOnly($this->fillable)
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
