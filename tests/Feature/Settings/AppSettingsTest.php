<?php

use App\Models\Setting;
use App\Models\User;
use App\Support\AppSettings;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

test('sin fila vale el default de config/stpro.php', function () {
    expect(AppSettings::instance()->get('workshop.warranty_days'))->toBe(90)
        ->and(AppSettings::instance()->get('numbering.work_order_prefix'))->toBe('OT-')
        ->and(AppSettings::instance()->bool('workshop.pickup_code_enabled'))->toBeTrue()
        ->and(AppSettings::instance()->get('no.existe', 'otro'))->toBe('otro')
        ->and(AppSettings::instance()->get('appearance.default_theme'))->toBeNull();
});

test('los defaults de la tabla 4.3 están en config/stpro.php', function () {
    expect(config('stpro.workshop'))->toMatchArray([
        'diagnosis_fee' => 0,
        'warranty_days' => 90,
        'quote_validity_days' => 15,
        'vat_mode' => 'included',
        'vat_rate' => 21,
        'intake_receipt_format' => 'a4',
        'thermal_width_mm' => 80,
        'pickup_reminder_days' => 7,
        'abandon_warning_days' => 15,
        'abandon_days' => 90,
        'public_link_days_after_close' => 30,
    ])->and(config('stpro.modules.agenda'))->toBeTrue()
        ->and(config('stpro.numbering.quote_prefix'))->toBe('P-')
        ->and(config('stpro.workshop.payment_methods'))->toBe(['cash', 'transfer', 'debit', 'credit', 'mercado_pago']);
});

test('una fila pisa el default, incluso con false y 0', function () {
    Setting::factory()->create(['key' => 'workshop.warranty_days', 'value' => 30]);
    Setting::factory()->create(['key' => 'workshop.pickup_code_enabled', 'value' => false]);
    Setting::factory()->create(['key' => 'workshop.diagnosis_fee', 'value' => 0]);

    $settings = AppSettings::instance();

    expect($settings->get('workshop.warranty_days'))->toBe(30)
        ->and($settings->get('workshop.pickup_code_enabled'))->toBeFalse()
        ->and($settings->get('workshop.diagnosis_fee'))->toBe(0);
});

test('set guarda el valor, lo lee de inmediato y lo registra en el log settings', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    AppSettings::instance()->set('workshop.warranty_days', 45);
    AppSettings::instance()->set('workshop.warranty_days', 60);

    expect(AppSettings::instance()->get('workshop.warranty_days'))->toBe(60)
        ->and(Setting::query()->where('key', 'workshop.warranty_days')->count())->toBe(1);

    $log = Activity::query()->where('log_name', 'settings')->where('event', 'updated')->latest('id')->first();

    expect($log)->not->toBeNull()
        ->and($log->causer_id)->toBe($user->id)
        ->and($log->subject_type)->toBe('setting')
        ->and($log->properties['attributes']['value'])->toBe(60)
        ->and($log->properties['old']['value'])->toBe(45)
        ->and(Activity::query()->where('log_name', 'settings')->where('event', 'created')->exists())->toBeTrue()
        ->and(Setting::query()->where('key', 'workshop.warranty_days')->value('updated_by'))->toBe($user->id);
});

test('rechaza claves que no son de parámetro', function (string $key) {
    expect(fn () => AppSettings::instance()->set($key, 1))->toThrow(InvalidArgumentException::class);
})->with(['sin punto', 'Con.Mayúsculas', 'a..b', "a.b'; drop"]);

test('lee la tabla una sola vez por request', function () {
    Setting::factory()->create(['key' => 'workshop.warranty_days', 'value' => 30]);
    $settings = AppSettings::instance();

    DB::enableQueryLog();
    $settings->get('workshop.warranty_days');
    $settings->get('workshop.vat_rate');
    $settings->get('numbering.quote_prefix');

    expect(DB::getQueryLog())->toHaveCount(1);
});

test('el binding es scoped: el worker no reutiliza datos viejos entre jobs', function () {
    Setting::factory()->create(['key' => 'workshop.warranty_days', 'value' => 30]);
    $first = AppSettings::instance();
    expect($first->get('workshop.warranty_days'))->toBe(30)
        ->and(AppSettings::instance())->toBe($first);

    // Another process changes the value while the "worker" is alive.
    DB::table('settings')->where('key', 'workshop.warranty_days')->update(['value' => '99']);
    expect(AppSettings::instance()->get('workshop.warranty_days'))->toBe(30);

    // The worker drops the scoped instances before each job.
    app()->forgetScopedInstances();

    expect(AppSettings::instance())->not->toBe($first)
        ->and(AppSettings::instance()->get('workshop.warranty_days'))->toBe(99);
});
