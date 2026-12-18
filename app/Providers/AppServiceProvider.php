<?php

namespace App\Providers;

use App\Enums\Module;
use App\Enums\PermissionName;
use App\Models\BusinessProfile;
use App\Models\Client;
use App\Models\CommonFault;
use App\Models\Device;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\Document;
use App\Models\Quote;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use App\Policies\ActivityPolicy;
use App\Policies\BusinessProfilePolicy;
use App\Policies\ClientPolicy;
use App\Policies\DeviceCatalogPolicy;
use App\Policies\DevicePolicy;
use App\Policies\DocumentPolicy;
use App\Policies\ModulePolicy;
use App\Policies\WorkOrderNotePolicy;
use App\Policies\WorkOrderPolicy;
use App\Policies\WorkshopSettingsPolicy;
use App\Support\AppSettings;
use App\Support\DestructiveCommandGuard;
use App\Support\Mail\MailSafety;
use App\Support\WorkshopSettings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One instance per request or queued job (the worker drops scoped
        // instances between jobs), so it never serves stale data.
        $this->app->scoped(BusinessProfile::class, fn () => BusinessProfile::resolveCurrent());
        $this->app->scoped(AppSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // No migrate:fresh / rollback / db:wipe on the development database or in production.
        DestructiveCommandGuard::apply();

        // Polymorphic columns (activity_log subject/causer, spatie's
        // model_has_roles / model_has_permissions) store these aliases instead
        // of class names, so renaming a class never orphans history. Enforced:
        // a model without an alias throws instead of silently storing its
        // class, so every new model that is logged or gets roles goes here.
        Relation::enforceMorphMap([
            'user' => User::class,
            'role' => Role::class,
            'permission' => Permission::class,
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
            'document' => Document::class,
            'quote' => Quote::class,
        ]);

        // Minimum 8 characters; in production also mixed case, numbers and
        // not present in known data leaks.
        Password::defaults(function () {
            $rule = Password::min(8);

            return $this->app->isProduction()
                ? $rule->mixedCase()->numbers()->uncompromised()
                : $rule;
        });

        // Forms that check the current password of a signed-in user (change
        // password, confirm password): 6 attempts per minute, counted per user
        // and per form, so a stolen session cannot brute force the password.
        RateLimiter::for('password', fn (Request $request) => Limit::perMinute(6)->by(
            ($request->user()?->getAuthIdentifier() ?? $request->ip()).'|'.$request->path(),
        ));

        // Work order documents and label: 30 per minute per user; regenerating
        // the receipt or the public link: 10 per minute; the public status
        // page: 30 per minute per IP. One counter per name.
        RateLimiter::for('work-order-documents', fn (Request $request) => Limit::perMinute(30)->by('wod|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('work-order-regenerate', fn (Request $request) => Limit::perMinute(10)->by('wor|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // The client's answer to a quote from the public link: 5 per minute per
        // IP and 20 per hour per link (a token shared by many IPs is still capped).
        RateLimiter::for('public-quote-decision', fn (Request $request) => [
            Limit::perMinute(5)->by('pqd-ip|'.$request->ip()),
            Limit::perHour(20)->by('pqd-token|'.hash('sha256', (string) $request->route('token'))),
        ]);
        RateLimiter::for('public-status', fn (Request $request) => Limit::perMinute(30)->by('ps|'.$request->ip()));

        // Guest forms (forgot password, reset password, accept invitation):
        // 6 per minute per IP, with one counter per form.
        foreach (['forgot-password', 'reset-password', 'accept-invitation'] as $name) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute(6)->by(
                $name.'|'.$request->ip(),
            ));
        }

        // Administrator actions on a user (resend invitation, send reset
        // link): 6 per minute per actor AND target user, with one counter per
        // action. The throttle runs before route model binding, so the
        // parameter can still be the raw id.
        foreach (['user-invitation', 'user-password-reset'] as $name) {
            RateLimiter::for($name, function (Request $request) use ($name) {
                $target = $request->route('user');
                $targetId = $target instanceof Model ? $target->getKey() : (string) $target;

                return Limit::perMinute(6)->by(
                    $name.'|'.($request->user()?->getAuthIdentifier() ?? $request->ip()).'|'.$targetId,
                );
            });
        }

        // Outside production no mail reaches a real address: everything goes
        // to mail.dev_catch_all and an SMTP mailer must be local (Mailpit).
        if (! $this->app->isProduction()) {
            MailSafety::redirectOutsideProduction();
            Event::listen(MessageSending::class, [MailSafety::class, 'guard']);
        }

        // Permissions of a switched-off module are denied even if a role still
        // holds them (also for the administrator). The rest is spatie's own
        // check (register_permission_check_method is off in config/permission.php
        // so that this callback is the first and only Gate::before).
        Gate::before(function (Authorizable $user, string $ability, array &$arguments = []) {
            $permission = PermissionName::tryFrom($ability);

            if ($permission !== null && ! $permission->isVisible()) {
                return false;
            }

            if (is_string($arguments[0] ?? null) && ! class_exists($arguments[0])) {
                $guard = array_shift($arguments);
            }

            if (method_exists($user, 'checkPermissionTo')) {
                return $user->checkPermissionTo($ability, $guard ?? null) ?: null;
            }

            return null;
        });

        Gate::policy(Activity::class, ActivityPolicy::class);
        Gate::policy(BusinessProfile::class, BusinessProfilePolicy::class);
        Gate::policy(Client::class, ClientPolicy::class);
        Gate::policy(Module::class, ModulePolicy::class);
        Gate::policy(Device::class, DevicePolicy::class);
        Gate::policy(WorkOrder::class, WorkOrderPolicy::class);
        Gate::policy(WorkOrderNote::class, WorkOrderNotePolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(WorkshopSettings::class, WorkshopSettingsPolicy::class);
        foreach ([DeviceType::class, DeviceBrand::class, DeviceModel::class, CommonFault::class] as $catalogModel) {
            Gate::policy($catalogModel, DeviceCatalogPolicy::class);
        }
    }
}
