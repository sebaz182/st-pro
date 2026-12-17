<?php

namespace App\Support;

use App\Enums\ActivityEvent;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Contracts\Activity;

/**
 * Explicit entries of the security module's activity log (docs/modulos/seguridad.md
 * section 8). The log name comes from the event: authentication events go to
 * "auth" and the rest to "security" (ActivityEvent::log()).
 *
 * The description stores the event key; the translated text is resolved when
 * the log is displayed (lang/es/activity.php). Never pass secrets (passwords,
 * tokens) in $properties. Request data (IP, user agent) is passed in by the
 * caller, so this class does not depend on the HTTP request.
 */
class SecurityActivity
{
    /**
     * @param  array<string, mixed>  $properties
     * @param  Model|null  $causer  null = the authenticated user, if any (activitylog default)
     */
    public static function log(
        ActivityEvent $event,
        ?Model $subject = null,
        array $properties = [],
        ?Model $causer = null,
    ): ?Activity {
        $logger = activity($event->log()->value)->event($event->value)->withProperties($properties);

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        if ($causer !== null) {
            $logger->causedBy($causer);
        }

        return $logger->log($event->value);
    }
}
