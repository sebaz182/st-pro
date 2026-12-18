<?php

namespace App\Actions\WorkOrders;

use App\Enums\ActivityEvent;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\SecurityActivity;

/**
 * Reads the device password. It is the only way out of the system: every read
 * leaves a "password_viewed" event in the log, without the value.
 */
class RevealDevicePassword
{
    /**
     * @return array{type: string, value: string}|null null when there is no password (never set or erased)
     */
    public function handle(User $actor, WorkOrder $order): ?array
    {
        $value = $order->device_password;

        if ($value === null || $order->device_password_type === null) {
            return null;
        }

        SecurityActivity::log(ActivityEvent::PasswordViewed, $order, [], $actor);

        return ['type' => $order->device_password_type->value, 'value' => $value];
    }
}
