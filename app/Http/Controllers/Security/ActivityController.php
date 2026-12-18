<?php

namespace App\Http\Controllers\Security;

use App\Enums\ActivityEvent;
use App\Enums\ActivityLog;
use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\Client;
use App\Models\CommonFault;
use App\Models\Device;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\Quote;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/**
 * Read-only activity log (docs/proyecto.md section 3). Every entry is
 * serialized ready to display: translated description, causer, subject,
 * field changes (before -> after) and request context.
 */
class ActivityController extends Controller
{
    private const PER_PAGE = 25;

    /**
     * Filterable subject types: query string key => model class. Each module
     * adds its models here (and a label in lang/es/activity.php "subjects").
     */
    private const SUBJECT_TYPES = [
        'user' => User::class,
        'role' => Role::class,
        'business_profile' => BusinessProfile::class,
        'setting' => Setting::class,
        'client' => Client::class,
        'device_type' => DeviceType::class,
        'device_brand' => DeviceBrand::class,
        'device_model' => DeviceModel::class,
        'device' => Device::class,
        'common_fault' => CommonFault::class,
        'work_order' => WorkOrder::class,
        'work_order_note' => WorkOrderNote::class,
        'quote' => Quote::class,
    ];

    /**
     * Keys inside "properties" that are shown as context, not as changes.
     */
    private const CONTEXT_KEYS = [
        'ip', 'user_agent', 'email', 'remember', 'via', 'reactivated', 'admin_role_assigned',
    ];

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Activity::class);

        $filters = $this->filters($request);

        $activities = Activity::query()
            ->with(['causer', 'subject'])
            ->when($filters['log'], fn (Builder $query, string $log) => $query->where('log_name', $log))
            ->when($filters['causer'], fn (Builder $query, int $causer) => $query
                ->where('causer_type', (new User)->getMorphClass())
                ->where('causer_id', $causer))
            ->when($filters['subject_type'], fn (Builder $query, string $type) => $query
                ->where('subject_type', (new (self::SUBJECT_TYPES[$type]))->getMorphClass()))
            ->when($filters['event'], fn (Builder $query, string $event) => $query->where('event', $event))
            ->when($filters['from'], fn (Builder $query, string $from) => $query->where('created_at', '>=', CarbonImmutable::parse($from)->startOfDay()))
            ->when($filters['to'], fn (Builder $query, string $to) => $query->where('created_at', '<=', CarbonImmutable::parse($to)->endOfDay()))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Activity $activity) => $this->serialize($activity));

        return Inertia::render('activity/Index', [
            'activities' => $activities,
            'filters' => $filters,
            'causers' => User::query()
                ->whereIn('id', Activity::query()
                    ->select('causer_id')
                    ->where('causer_type', (new User)->getMorphClass())
                    ->distinct())
                ->orderBy('name')
                ->get(['id', 'name']),
            'subject_types' => collect(self::SUBJECT_TYPES)
                ->keys()
                ->map(fn (string $type) => ['value' => $type, 'label' => __("activity.subjects.{$type}")])
                ->values(),
            'events' => ActivityEvent::options(),
            'logs' => ActivityLog::options(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Activity $activity): array
    {
        $properties = $activity->properties?->toArray() ?? [];
        $subjectType = $this->subjectTypeKey($activity->subject_type);

        return [
            'id' => $activity->id,
            'log' => $activity->log_name,
            'log_label' => $this->logLabel($activity->log_name),
            'event' => $activity->event,
            'event_label' => $this->eventLabel($activity->event),
            'description' => $this->description($activity->event, $subjectType),
            'created_at' => $activity->created_at?->toIso8601String(),
            'causer' => $activity->causer instanceof User
                ? ['id' => $activity->causer->id, 'name' => $activity->causer->name]
                : null,
            'subject' => $activity->subject_type === null ? null : [
                'type' => $subjectType,
                'type_label' => $subjectType ? __("activity.subjects.{$subjectType}") : class_basename($activity->subject_type),
                'id' => $activity->subject_id,
                // The subject may have been deleted: fall back to the logged name.
                'label' => $activity->subject?->name
                    ?? data_get($properties, 'attributes.name')
                    ?? data_get($properties, 'old.name'),
                // exists: the row is still in the database (a soft deleted
                // subject is still loaded, see subject_returns_soft_deleted_models).
                // deleted: it was soft deleted. Either one shows "(eliminado)".
                'exists' => $activity->subject !== null,
                'deleted' => $this->isTrashed($activity->subject),
            ],
            'changes' => $this->changes($properties, $subjectType),
            'context' => $this->context($properties),
        ];
    }

    /**
     * Field changes from the "old" / "attributes" properties.
     *
     * @param  array<string, mixed>  $properties
     * @return list<array{field: string, label: string, old: mixed, new: mixed}>
     */
    private function changes(array $properties, ?string $subjectType = null): array
    {
        $old = (array) ($properties['old'] ?? []);
        $new = (array) ($properties['attributes'] ?? []);

        return collect(array_unique([...array_keys($old), ...array_keys($new)]))
            ->map(fn (string $field) => [
                'field' => $field,
                // A field may mean something else per subject: a label in
                // activity.subject_fields.<subject>.<field> takes precedence.
                'label' => $subjectType !== null && Lang::has("activity.subject_fields.{$subjectType}.{$field}")
                    ? __("activity.subject_fields.{$subjectType}.{$field}")
                    : $this->fieldLabel($field),
                'old' => $old[$field] ?? null,
                'new' => $new[$field] ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * Label of a changed attribute (the raw name when it has no translation).
     */
    private function fieldLabel(string $field): string
    {
        return Lang::has("activity.fields.{$field}") ? __("activity.fields.{$field}") : $field;
    }

    /**
     * Request context of authentication events (IP, user agent, attempted email).
     *
     * @param  array<string, mixed>  $properties
     * @return list<array{key: string, label: string, value: mixed}>
     */
    private function context(array $properties): array
    {
        return collect(self::CONTEXT_KEYS)
            ->filter(fn (string $key) => array_key_exists($key, $properties))
            ->map(fn (string $key) => [
                'key' => $key,
                'label' => __("activity.context.{$key}"),
                'value' => $properties[$key],
            ])
            ->values()
            ->all();
    }

    private function isTrashed(?Model $subject): bool
    {
        return $subject !== null
            && in_array(SoftDeletes::class, class_uses_recursive($subject), true)
            && $subject->trashed();
    }

    private function eventLabel(?string $event): ?string
    {
        if ($event === null) {
            return null;
        }

        return Lang::has("activity.events.{$event}") ? __("activity.events.{$event}") : $event;
    }

    private function logLabel(?string $log): ?string
    {
        return $log === null ? null : (ActivityLog::tryFrom($log)?->label() ?? $log);
    }

    private function description(?string $event, ?string $subjectType): ?string
    {
        if ($event !== null && $subjectType !== null && Lang::has("activity.descriptions.{$subjectType}.{$event}")) {
            return __("activity.descriptions.{$subjectType}.{$event}");
        }

        return $this->eventLabel($event);
    }

    private function subjectTypeKey(?string $morphClass): ?string
    {
        if ($morphClass === null) {
            return null;
        }

        foreach (self::SUBJECT_TYPES as $key => $class) {
            if ($morphClass === $class || $morphClass === (new $class)->getMorphClass()) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Query string filters, sanitized against whitelists (invalid values are ignored).
     *
     * @return array{log: string|null, causer: int|null, subject_type: string|null, event: string|null, from: string|null, to: string|null}
     */
    private function filters(Request $request): array
    {
        $causer = filter_var($request->query('causer'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $subjectType = $request->query('subject_type');
        $event = $request->query('event');
        $log = $request->query('log');

        return [
            'log' => is_string($log) && in_array($log, ActivityLog::values(), true) ? $log : null,
            'causer' => $causer === false ? null : $causer,
            'subject_type' => is_string($subjectType) && array_key_exists($subjectType, self::SUBJECT_TYPES) ? $subjectType : null,
            'event' => is_string($event) && in_array($event, ActivityEvent::values(), true) ? $event : null,
            'from' => $this->date($request->query('from')),
            'to' => $this->date($request->query('to')),
        ];
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }
}
