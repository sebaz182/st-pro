<?php

/*
 * Retention of the activity log: "auth" events are deleted after N days
 * (ACTIVITY_AUTH_RETENTION_DAYS, 90 by default); other logs never.
 */

use App\Enums\ActivityLog;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Spatie\Activitylog\Models\Activity;

function logActivityDaysAgo(ActivityLog $log, int $days): Activity
{
    return activity($log->value)->createdAt(now()->subDays($days))->log('test');
}

test('borra los eventos "auth" más viejos que la retención', function () {
    $old = logActivityDaysAgo(ActivityLog::Auth, 91);

    $this->artisan('activity:prune-auth')->assertSuccessful();

    expect(Activity::find($old->id))->toBeNull();
});

test('conserva los eventos "auth" recientes', function () {
    $recent = logActivityDaysAgo(ActivityLog::Auth, 89);

    $this->artisan('activity:prune-auth')->assertSuccessful();

    expect(Activity::find($recent->id))->not->toBeNull();
});

test('nunca borra eventos "security" ni de otros módulos, por viejos que sean', function () {
    $security = logActivityDaysAgo(ActivityLog::Security, 5000);
    $other = activity('another_module')->createdAt(now()->subDays(5000))->log('test');

    $this->artisan('activity:prune-auth')->assertSuccessful();

    expect(Activity::find($security->id))->not->toBeNull()
        ->and(Activity::find($other->id))->not->toBeNull();
});

test('usa la retención configurada', function () {
    config(['activitylog.auth_retention_days' => 10]);
    $old = logActivityDaysAgo(ActivityLog::Auth, 11);
    $recent = logActivityDaysAgo(ActivityLog::Auth, 9);

    $this->artisan('activity:prune-auth')->assertSuccessful();

    expect(Activity::find($old->id))->toBeNull()
        ->and(Activity::find($recent->id))->not->toBeNull();
});

test('con una retención inválida no borra nada y falla', function () {
    config(['activitylog.auth_retention_days' => 0]);
    $auth = logActivityDaysAgo(ActivityLog::Auth, 1);

    $this->artisan('activity:prune-auth')->assertFailed();

    expect(Activity::find($auth->id))->not->toBeNull();
});

test('está programado una vez por día', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event) => str_contains((string) $event->command, 'activity:prune-auth'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 0 * * *');
});
