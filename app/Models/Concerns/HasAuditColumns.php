<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Fills created_by / updated_by with the authenticated user, only when there
 * is one (seeders, queued jobs and guests leave the columns untouched).
 *
 * Models may override auditIgnoredAttributes() to list technical columns whose
 * changes alone must not count as a modification (e.g. remember_token).
 */
trait HasAuditColumns
{
    public static function bootHasAuditColumns(): void
    {
        static::creating(function (Model $model) {
            if (! Auth::check()) {
                return;
            }

            $model->created_by ??= Auth::id();
            $model->updated_by ??= Auth::id();
        });

        static::updating(function (Model $model) {
            if (! Auth::check()) {
                return;
            }

            $ignored = [...$model->auditIgnoredAttributes(), $model->getUpdatedAtColumn(), 'updated_by'];

            if (array_diff(array_keys($model->getDirty()), $ignored) === []) {
                return;
            }

            $model->updated_by = Auth::id();
        });
    }

    /**
     * Attributes whose changes alone do not update updated_by.
     *
     * @return list<string>
     */
    public function auditIgnoredAttributes(): array
    {
        return [];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
