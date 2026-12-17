<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Spatie\Activitylog\CauserResolver;

/**
 * Runs a callback with an explicit causer for the activity log entries that
 * models write through LogsActivity, so actions that receive "User $actor"
 * log that user even outside a web request (API, commands, queued jobs). A
 * null actor (the system) falls back to the default resolution (the
 * authenticated user, none in commands). Calls can be nested.
 */
final class ActivityCauser
{
    /**
     * @var list<User|null>
     */
    private static array $stack = [];

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function as(?User $actor, Closure $callback): mixed
    {
        $resolver = app(CauserResolver::class);
        self::$stack[] = $actor;
        $resolver->setCauser($actor);

        try {
            return $callback();
        } finally {
            array_pop(self::$stack);
            $resolver->setCauser(self::$stack === [] ? null : self::$stack[array_key_last(self::$stack)]);
        }
    }
}
