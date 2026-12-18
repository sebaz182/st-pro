<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The work order is not in a state the action accepts: someone else changed
 * it (or the screen was old). Rendered as 409 for JSON and as a redirect back
 * with a message for Inertia (bootstrap/app.php).
 */
class StaleWorkOrderException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('work_orders.errors.stale'));
    }
}
