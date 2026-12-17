<?php

use Spatie\Backup\Notifications\Notifiable;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Cleanup\Strategies\DefaultStrategy;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes;

/*
|--------------------------------------------------------------------------
| Backups (one per installation)
|--------------------------------------------------------------------------
|
| Database (mysqldump) + storage/app/private, in a zip encrypted with
| AES-256 (BACKUP_ARCHIVE_PASSWORD). Destinations: the "backups" disk on the
| server and, when BACKUP_S3_ENABLED, the external S3-compatible bucket
| ("backup_s3" disk, config/filesystems.php). The key of the bucket is
| write-only: the retention of the external copy is a lifecycle rule of the
| bucket, so backup:clean only runs against the local disk (routes/console.php).
| .env and APP_KEY are NOT part of the backup: they are kept apart.
*/

$destinationDisks = filter_var(env('BACKUP_S3_ENABLED', false), FILTER_VALIDATE_BOOL)
    ? ['backups', 'backup_s3']
    : ['backups'];

// Failures only. Without BACKUP_ALERT_MAIL_TO nothing is mailed (the log keeps them).
$failureChannels = filled(env('BACKUP_ALERT_MAIL_TO')) ? ['mail'] : [];

return [

    // Not part of the package: turns on the schedule of routes/console.php
    // (only in production; locally nothing is backed up by the scheduler).
    'schedule_enabled' => filter_var(env('BACKUP_SCHEDULE_ENABLED', false), FILTER_VALIDATE_BOOL),

    'backup' => [

        'name' => env('BACKUP_NAME', 'st-pro'),

        'source' => [

            'files' => [
                // Private files (attachments and generated documents).
                'include' => [
                    storage_path('app/private'),
                ],
                'exclude' => [],
                'follow_links' => false,
                'ignore_unreadable_directories' => false,
                'relative_path' => base_path(),
            ],

            'databases' => [
                env('DB_CONNECTION', 'mysql'),
            ],
        ],

        'database_dump_compressor' => null,
        'database_dump_file_timestamp_format' => null,
        'database_dump_filename_base' => 'database',
        'database_dump_file_extension' => '',

        'destination' => [
            'compression_method' => ZipArchive::CM_DEFAULT,
            'compression_level' => 9,
            'filename_prefix' => '',
            'disks' => $destinationDisks,
        ],

        'temporary_directory' => storage_path('app/backup-temp'),

        'password' => env('BACKUP_ARCHIVE_PASSWORD'),

        // AES-256 (default of the package when a password is set).
        'encryption' => 'default',

        'tries' => 1,
        'retry_delay' => 0,
    ],

    'notifications' => [

        'notifications' => [
            BackupHasFailedNotification::class => $failureChannels,
            UnhealthyBackupWasFoundNotification::class => $failureChannels,
            CleanupHasFailedNotification::class => $failureChannels,
        ],

        'notifiable' => Notifiable::class,

        'mail' => [
            // Placeholder when empty: the package rejects an empty address (no mail
            // is sent then, see $failureChannels).
            'to' => (string) (env('BACKUP_ALERT_MAIL_TO') ?: 'alerts@invalid.test'),
            'from' => [
                'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
                'name' => env('MAIL_FROM_NAME', 'ST Pro'),
            ],
        ],

        'slack' => ['webhook_url' => '', 'channel' => null, 'username' => null, 'icon' => null],
        'discord' => ['webhook_url' => '', 'username' => '', 'avatar_url' => ''],
    ],

    // backup:monitor (daily): alerts when the last backup is older than a day
    // or the total exceeds the expected size.
    'monitor_backups' => [
        [
            'name' => env('BACKUP_NAME', 'st-pro'),
            'disks' => ['backups'],
            'health_checks' => [
                MaximumAgeInDays::class => 1,
                MaximumStorageInMegabytes::class => (int) (env('BACKUP_MAX_MEGABYTES') ?: 20000),
            ],
        ],
    ],

    // 7 daily, 4 weekly, 12 monthly and 2 yearly.
    'cleanup' => [
        'strategy' => DefaultStrategy::class,

        'default_strategy' => [
            'keep_all_backups_for_days' => 7,
            'keep_daily_backups_for_days' => 0,
            'keep_weekly_backups_for_weeks' => 4,
            'keep_monthly_backups_for_months' => 12,
            'keep_yearly_backups_for_years' => 2,
            'delete_oldest_backups_when_using_more_megabytes_than' => (int) (env('BACKUP_MAX_MEGABYTES') ?: 20000),
        ],

        'tries' => 1,
        'retry_delay' => 0,
    ],

];
