<?php

namespace App\Http\Concerns;

use Illuminate\Support\Facades\Lang;
use Spatie\Activitylog\Models\Activity;

/**
 * Activity log entries of one kind of subject for the history screens: the
 * translated event and the list of changes with their labels.
 */
trait PresentsActivity
{
    /**
     * @return array<string, mixed>
     */
    protected function presentActivity(Activity $activity, string $subjectKey): array
    {
        $event = $activity->event;

        return [
            'id' => $activity->id,
            'event' => $event,
            'event_label' => $this->activityEventLabel($event, $subjectKey),
            'created_at' => $activity->created_at?->toIso8601String(),
            'causer' => $activity->causer?->name,
            'changes' => $this->activityChanges($activity),
        ];
    }

    private function activityEventLabel(?string $event, string $subjectKey): ?string
    {
        if ($event === null) {
            return null;
        }

        return Lang::has("activity.descriptions.{$subjectKey}.{$event}")
            ? __("activity.descriptions.{$subjectKey}.{$event}")
            : (Lang::has("activity.events.{$event}") ? __("activity.events.{$event}") : $event);
    }

    /**
     * @return list<array{field: string, label: string, old: mixed, new: mixed}>
     */
    private function activityChanges(Activity $activity): array
    {
        $old = (array) ($activity->properties['old'] ?? []);
        $new = (array) ($activity->properties['attributes'] ?? []);

        return collect(array_unique([...array_keys($old), ...array_keys($new)]))
            ->map(fn (string $field) => [
                'field' => $field,
                'label' => Lang::has("activity.fields.{$field}") ? __("activity.fields.{$field}") : $field,
                'old' => $old[$field] ?? null,
                'new' => $new[$field] ?? null,
            ])
            ->values()
            ->all();
    }
}
