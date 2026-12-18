<?php

use App\Support\BusinessClock;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Activity log retention: deletes only "auth" events older than
// config('activitylog.auth_retention_days'). Other logs are never deleted.
Schedule::command('activity:prune-auth')->daily()->withoutOverlapping();

// Backups (one per installation), times in the time zone of the business: database + private files,
// the cleanup only of the local disk (the key of the external bucket is
// write-only, its retention is a lifecycle rule of the bucket) and the daily
// monitor. Only with BACKUP_SCHEDULE_ENABLED=true (production).
$backupTimezone = BusinessClock::scheduleTimezone();

Schedule::command('backup:run')
    ->timezone($backupTimezone)
    ->dailyAt('04:30')
    ->withoutOverlapping(120)
    ->onOneServer()
    ->when(fn () => (bool) config('backup.schedule_enabled'));

Schedule::call(function () {
    config(['backup.backup.destination.disks' => ['backups']]);
    Artisan::call('backup:clean');
})
    ->name('backup:clean-local')
    ->timezone($backupTimezone)
    ->dailyAt('04:50')
    ->withoutOverlapping()
    ->onOneServer()
    ->when(fn () => (bool) config('backup.schedule_enabled'));

Schedule::command('backup:monitor')
    ->timezone($backupTimezone)
    ->dailyAt('09:00')
    ->onOneServer()
    ->when(fn () => (bool) config('backup.schedule_enabled'));

// Daily tasks of the workshop (quotes expire at the end of their valid_until day), time in the business time zone.
Schedule::command('workshop:daily')
    ->timezone($backupTimezone)
    ->dailyAt('00:15')
    ->withoutOverlapping()
    ->onOneServer();
