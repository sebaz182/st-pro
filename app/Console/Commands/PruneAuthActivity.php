<?php

namespace App\Console\Commands;

use App\Enums\ActivityLog;
use Illuminate\Console\Command;
use Spatie\Activitylog\ActivitylogServiceProvider;

/**
 * Retention of the activity log (docs/modulos/seguridad.md, section 8):
 * deletes ONLY the "auth" events older than the configured number of days.
 * Any other log name ("security" and future modules) is never deleted, so
 * this command replaces spatie's "activitylog:clean", which can delete
 * every log when called without a log name.
 */
class PruneAuthActivity extends Command
{
    protected $signature = 'activity:prune-auth';

    protected $description = 'Delete authentication events (log "auth") older than the configured retention';

    public function handle(): int
    {
        $days = config('activitylog.auth_retention_days');

        if (! is_int($days) || $days < 1) {
            $this->error('activitylog.auth_retention_days must be an integer of at least 1.');

            return self::FAILURE;
        }

        $cutoff = now()->subDays($days);

        $deleted = ActivitylogServiceProvider::getActivityModelInstance()
            ->newQuery()
            ->where('log_name', ActivityLog::Auth->value)
            ->where('created_at', '<', $cutoff)
            ->delete();

        $this->info("Deleted {$deleted} \"auth\" activity records older than {$days} days.");

        return self::SUCCESS;
    }
}
