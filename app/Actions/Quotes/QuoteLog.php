<?php

namespace App\Actions\Quotes;

use App\Enums\ActivityEvent;
use App\Enums\ActivityLog;
use App\Models\Quote;
use App\Models\User;

/**
 * Explicit entries of the workshop log for a quote (docs/modulos/presupuestos.md
 * 11.6). Never the snapshot nor the public token; the IP only in public decisions.
 * Without an actor the entry has no causer (system or client), even if someone
 * happens to be logged in on that request.
 */
final class QuoteLog
{
    /**
     * @param  array<string, mixed>  $extra  more entries of "attributes"
     */
    public static function record(ActivityEvent $event, Quote $quote, ?User $actor, array $extra = [], ?string $ip = null): void
    {
        // work_order_id lets the history of the work order find the entries of a discarded draft too.
        $properties = ['work_order_id' => $quote->work_order_id, 'attributes' => [
            'code' => $quote->code,
            'kind' => $quote->kind?->value,
            'revision' => $quote->revision,
            'total' => $quote->total,
            'amount_due' => $quote->amount_due,
            ...$extra,
        ]];

        if ($ip !== null) {
            $properties['ip'] = $ip;
        }

        $logger = activity(ActivityLog::Workshop->value)
            ->event($event->value)
            ->performedOn($quote)
            ->withProperties($properties);

        $actor === null ? $logger->causedByAnonymous() : $logger->causedBy($actor);

        $logger->log($event->value);
    }
}
