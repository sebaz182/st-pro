<?php

namespace App\Models;

use App\Enums\ActivityLog;
use App\Enums\DefaultRole;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    use LogsActivity;

    /**
     * Key (roles.key) of the system administrator role. Only used for the "at
     * least one active administrator" invariant and by the seeders;
     * authorization always checks permissions.
     */
    public const ADMIN = DefaultRole::Admin->value;

    /**
     * Only name and guard_name are mass assignable. The key and is_system
     * flag are set explicitly (forceFill) by seeders, never from user input.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'guard_name',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    /**
     * The role with the given stable key (null when it does not exist).
     */
    public static function findByKey(string|DefaultRole $key, string $guard = 'web'): ?self
    {
        $key = $key instanceof DefaultRole ? $key->value : $key;

        return static::query()->where('key', $key)->where('guard_name', $guard)->first();
    }

    /**
     * The system administrator role.
     */
    public function scopeAdmin(Builder $query): Builder
    {
        return $query->where('key', self::ADMIN)->where('guard_name', 'web');
    }

    public function isAdmin(): bool
    {
        return $this->key === self::ADMIN;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(ActivityLog::Security->value)
            ->logOnly(['name'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
