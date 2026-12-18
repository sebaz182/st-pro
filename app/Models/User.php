<?php

namespace App\Models;

use App\Enums\ActivityLog;
use App\Enums\UserStatus;
use App\Models\Concerns\HasAuditColumns;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\UserInvitationNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasAuditColumns, HasFactory, HasRoles, LogsActivity, Notifiable;

    /**
     * Only name and email are mass assignable. Password, status and audit
     * columns are always set explicitly with forceFill().
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'deactivated_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_technician' => 'boolean',
        ];
    }

    /**
     * Emails are stored trimmed and in lowercase.
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => $value === null ? null : Str::lower(trim($value)),
        );
    }

    // ---------------------------------------------------------------------
    // Activity log
    // ---------------------------------------------------------------------

    public function getActivitylogOptions(): LogOptions
    {
        // Never log password or remember_token.
        return LogOptions::defaults()
            ->useLogName(ActivityLog::Security->value)
            ->logOnly(['name', 'email', 'deactivated_at', 'is_technician'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Changes to these columns alone do not update updated_by.
     *
     * @return list<string>
     */
    public function auditIgnoredAttributes(): array
    {
        return ['remember_token', 'last_login_at'];
    }

    // ---------------------------------------------------------------------
    // Scopes
    // ---------------------------------------------------------------------

    /**
     * Users that can log in. Modules must use it to list assignable users.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotNull('password')->whereNull('deactivated_at');
    }

    /**
     * Users that can be assigned as technicians (work orders and appointments):
     * marked as technician and active. Being a technician is an attribute of
     * the person, not a permission (docs/proyecto.md section 2.1).
     */
    public function scopeAssignableTechnicians(Builder $query): Builder
    {
        return $query->active()->where('is_technician', true);
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->whereNotNull('deactivated_at');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('password')->whereNull('deactivated_at');
    }

    public function scopeStatus(Builder $query, UserStatus $status): Builder
    {
        return match ($status) {
            UserStatus::Active => $query->active(),
            UserStatus::Inactive => $query->inactive(),
            UserStatus::Pending => $query->pending(),
        };
    }

    /**
     * Search by name or email.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes($term, '\\%_').'%';

        return $query->where(function (Builder $query) use ($like) {
            $query->where('name', 'like', $like)
                ->orWhere('email', 'like', $like);
        });
    }

    // ---------------------------------------------------------------------
    // Status helpers
    // ---------------------------------------------------------------------

    public function status(): UserStatus
    {
        return match (true) {
            $this->deactivated_at !== null => UserStatus::Inactive,
            $this->password === null => UserStatus::Pending,
            default => UserStatus::Active,
        };
    }

    public function isActive(): bool
    {
        return $this->status() === UserStatus::Active;
    }

    public function isPending(): bool
    {
        return $this->status() === UserStatus::Pending;
    }

    public function isInactive(): bool
    {
        return $this->status() === UserStatus::Inactive;
    }

    // ---------------------------------------------------------------------
    // Actions
    // ---------------------------------------------------------------------

    /**
     * Create a new invitation token (replacing any previous one) and send the
     * invitation link. The notification is queued after the transaction commits.
     */
    public function sendInvitation(): void
    {
        $token = Password::broker('invitations')->createToken($this);

        $this->notify(new UserInvitationNotification($token));
    }

    /**
     * Whether the user has an invitation token that has not expired yet.
     */
    public function hasValidInvitation(): bool
    {
        return DB::table(config('auth.passwords.invitations.table'))
            ->where('email', $this->getEmailForPasswordReset())
            ->where('created_at', '>', now()->subMinutes((int) config('auth.passwords.invitations.expire')))
            ->exists();
    }

    /**
     * Delete pending invitation and password reset tokens for this user.
     */
    public function deleteAuthTokens(): void
    {
        Password::broker('invitations')->deleteToken($this);
        Password::broker('users')->deleteToken($this);
    }

    /**
     * Deactivate the user: closes every session, invalidates "remember me" and
     * deletes pending tokens. Logging of the event is the caller's job, so the
     * model "updated" entry is skipped to avoid duplicates.
     */
    public function deactivate(): void
    {
        $this->forceFill([
            'deactivated_at' => now(),
            'remember_token' => Str::random(60),
        ]);

        $this->disableLogging()->save();
        $this->enableLogging();

        DB::table(config('session.table', 'sessions'))->where('user_id', $this->getKey())->delete();

        $this->deleteAuthTokens();
    }

    /**
     * Reactivate the user. A user deactivated while pending goes back to pending.
     */
    public function activate(): void
    {
        $this->forceFill(['deactivated_at' => null]);

        $this->disableLogging()->save();
        $this->enableLogging();
    }

    /**
     * Record a successful login without touching updated_at / updated_by and
     * without producing a model activity entry.
     */
    public function recordLogin(): void
    {
        $this->forceFill(['last_login_at' => now()]);
        $this->timestamps = false;

        try {
            $this->saveQuietly();
        } finally {
            $this->timestamps = true;
        }
    }

    // ---------------------------------------------------------------------
    // Permissions (anti-escalation helpers)
    // ---------------------------------------------------------------------

    /**
     * Names of every permission the user has (direct and through roles).
     *
     * @return Collection<int, string>
     */
    public function permissionNames(): Collection
    {
        return $this->getAllPermissions()->pluck('name')->unique()->values();
    }

    /**
     * Whether every given permission name is held by this user.
     *
     * @param  iterable<string>  $permissions
     */
    public function holdsAllPermissions(iterable $permissions): bool
    {
        $mine = $this->permissionNames();

        return collect($permissions)->every(fn (string $name) => $mine->contains($name));
    }

    /**
     * Whether $other's permissions are a subset of this user's permissions.
     */
    public function hasAllPermissionsOf(User $other): bool
    {
        return $this->holdsAllPermissions($other->permissionNames());
    }

    /**
     * Whether this user may grant the given role (its permissions are a subset of the user's).
     */
    public function canGrantRole(Role $role): bool
    {
        return $this->holdsAllPermissions($role->permissions->pluck('name'));
    }

    /**
     * Whether the user is the last active user holding the system admin role.
     * Must be called inside a DB transaction.
     *
     * The query joins users, model_has_roles and roles with FOR UPDATE, so it is
     * a locking ("current") read on the three tables: it locks the admin role
     * row (a mutex for every last-admin check), the admins' pivot rows and user
     * rows, and always sees the latest committed data. A subquery (whereHas)
     * would read model_has_roles from the transaction snapshot instead, and two
     * concurrent requests could each remove "the other" admin.
     */
    public function isLastActiveAdmin(): bool
    {
        $pivot = config('permission.table_names.model_has_roles');
        $roles = config('permission.table_names.roles');
        $morphKey = config('permission.column_names.model_morph_key');

        $adminIds = static::query()
            ->active()
            ->join($pivot, function ($join) use ($pivot, $morphKey) {
                $join->on("{$pivot}.{$morphKey}", '=', $this->qualifyColumn('id'))
                    ->where("{$pivot}.model_type", $this->getMorphClass());
            })
            ->join($roles, "{$roles}.id", '=', "{$pivot}.role_id")
            ->where("{$roles}.key", Role::ADMIN)
            ->where("{$roles}.guard_name", 'web')
            ->lockForUpdate()
            ->pluck($this->qualifyColumn('id'));

        return $adminIds->count() <= 1 && $adminIds->contains($this->getKey());
    }

    // ---------------------------------------------------------------------
    // Notifications
    // ---------------------------------------------------------------------

    /**
     * Send the (queued, Spanish) password reset notification.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /** @return HasMany<WorkOrder, $this> */
    public function assignedWorkOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class, 'technician_id');
    }
}
