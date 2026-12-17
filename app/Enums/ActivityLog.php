<?php

namespace App\Enums;

/**
 * Log names of the activity log ("log_name" column). Authentication events
 * (login, logout, failed login) go to "auth", so they can be filtered and
 * retained for a different period than the security events. Each module adds
 * its own case here (and a label in lang/es/activity.php "logs").
 */
enum ActivityLog: string
{
    case Security = 'security';
    case Auth = 'auth';
    case Settings = 'settings';
    case Clients = 'clients';
    case Workshop = 'workshop';

    public function label(): string
    {
        return __('activity.logs.'.$this->value);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $log) => ['value' => $log->value, 'label' => $log->label()],
            self::cases(),
        );
    }
}
