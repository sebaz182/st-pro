<?php

use App\Enums\PermissionName;
use App\Enums\Province;
use App\Enums\TaxCondition;
use App\Models\BusinessProfile;
use App\Models\Setting;
use App\Support\AppSettings;
use App\Support\BusinessDetails;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    // The screen (resources/js/pages/settings/Business.vue) is built by frontend-ux.
    config(['inertia.testing.ensure_pages_exist' => false]);
    $this->admin = userWithPermissions([PermissionName::SettingsBusiness]);
});

function businessPayload(array $overrides = []): array
{
    return [
        'name' => 'Taller Pérez',
        'timezone' => 'America/Argentina/Buenos_Aires',
        'currency_code' => 'ARS',
        'currency_symbol' => '$',
        ...$overrides,
    ];
}

test('sin datos cargados la pantalla muestra el formulario vacío con las opciones', function () {
    $this->actingAs($this->admin)
        ->get(route('business.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Business')
            ->where('business.name', '')
            ->where('business.is_configured', false)
            ->where('business.timezone', 'America/Argentina/Buenos_Aires')
            ->where('business.theme_enabled', false)
            ->where('business.logo_url', null)
            ->where('default_theme', null)
            ->where('effective_default_theme', 'system')
            ->has('options.provinces', 24)
            ->has('options.tax_conditions', 4)
            ->has('options.palettes', 5)
            ->has('options.user_themes', 4)
            ->has('options.brand_colors')
            ->has('theme_preview.variables')
            ->where('theme_preview.warnings', fn ($w) => count($w) === 0)
            ->where('can.update', true));
});

test('la pantalla no envía columnas de auditoría ni rutas internas del logo', function () {
    BusinessProfile::factory()->create(['logo_path' => 'business/abc.png']);

    $this->actingAs($this->admin)->get(route('business.edit'))->assertInertia(function (Assert $page) {
        $keys = array_keys($page->toArray()['props']['business']);

        expect($keys)->not->toContain('created_by', 'updated_by', 'id', 'logo_path', 'logo_raster_path', 'created_at');
    });
});

test('la primera vez crea la fila y después actualiza la misma', function () {
    $this->actingAs($this->admin);

    $this->put(route('business.update'), businessPayload())->assertRedirect(route('business.edit'))->assertSessionHas('success');

    expect(BusinessProfile::query()->count())->toBe(1)
        ->and(BusinessProfile::current()->name)->toBe('Taller Pérez')
        ->and(BusinessProfile::query()->first()->created_by)->toBe($this->admin->id);

    $this->put(route('business.update'), businessPayload(['name' => 'Taller Gómez', 'city' => 'Rosario', 'province' => 'santa_fe', 'tax_condition' => 'monotax']))
        ->assertSessionHasNoErrors();

    $profile = BusinessProfile::query()->sole();

    expect($profile->name)->toBe('Taller Gómez')
        ->and($profile->province)->toBe(Province::SantaFe)
        ->and($profile->tax_condition)->toBe(TaxCondition::Monotax)
        // The scoped instance was refreshed by the save.
        ->and(BusinessProfile::current()->name)->toBe('Taller Gómez');

    $log = Activity::query()->where('log_name', 'settings')->where('subject_type', 'business_profile')->where('event', 'updated')->latest('id')->first();
    expect($log->properties['attributes']['name'])->toBe('Taller Gómez')
        ->and($log->causer_id)->toBe($this->admin->id);
});

test('normaliza CUIT, color, sitio, mail, moneda y código postal', function () {
    $this->actingAs($this->admin);

    $this->put(route('business.update'), businessPayload([
        'tax_id' => '20-11111111-2',
        'brand_color' => '#1D4ED8',
        'website' => 'www.taller.com.ar',
        'email' => '  Contacto@Taller.COM ',
        'currency_code' => 'usd',
        'currency_symbol' => 'US$',
        'postal_code' => 'S2000ABC',
    ]))->assertSessionHasNoErrors();

    $profile = BusinessProfile::query()->sole();

    expect($profile->tax_id)->toBe('20111111112')
        ->and($profile->formattedTaxId())->toBe('20-11111111-2')
        ->and($profile->brand_color)->toBe('#1d4ed8')
        ->and($profile->website)->toBe('https://www.taller.com.ar')
        ->and($profile->email)->toBe('contacto@taller.com')
        ->and($profile->currency_code)->toBe('USD')
        ->and($profile->postal_code)->toBe('S2000ABC');
});

test('validaciones del negocio', function (array $override, string $field) {
    $this->actingAs($this->admin);

    $this->put(route('business.update'), businessPayload($override))->assertSessionHasErrors($field);

    expect(BusinessProfile::query()->count())->toBe(0);
})->with([
    'nombre vacío' => [['name' => ''], 'name'],
    'nombre larguísimo' => [['name' => str_repeat('a', 121)], 'name'],
    'CUIT con dígito verificador malo' => [['tax_id' => '20111111113'], 'tax_id'],
    'CUIT corto' => [['tax_id' => '1234'], 'tax_id'],
    'condición de IVA inexistente' => [['tax_condition' => 'otra'], 'tax_condition'],
    'provincia inexistente' => [['province' => 'atlantida'], 'province'],
    'color sin #' => [['brand_color' => '1d4ed8'], 'brand_color'],
    'color con CSS' => [['brand_color' => 'red;}body{display:none'], 'brand_color'],
    'color de tres dígitos' => [['brand_color' => '#fff'], 'brand_color'],
    'mail inválido' => [['email' => 'no-es-un-mail'], 'email'],
    'sitio con javascript' => [['website' => 'javascript:alert(1)'], 'website'],
    'zona horaria inexistente' => [['timezone' => 'Marte/Olimpo'], 'timezone'],
    'sin zona horaria' => [['timezone' => ''], 'timezone'],
    'moneda de dos letras' => [['currency_code' => 'AR'], 'currency_code'],
    'moneda con números' => [['currency_code' => 'A1S'], 'currency_code'],
    'teléfono con letras' => [['phone' => 'llamar ya'], 'phone'],
    'WhatsApp sin código de país' => [['whatsapp' => '11 1234-5678'], 'whatsapp'],
    'red social desconocida' => [['social_media' => ['myspace' => '@x']], 'social_media'],
    'código postal inválido' => [['postal_code' => '12'], 'postal_code'],
]);

test('los datos del negocio guardan tipos: redes como json y enums', function () {
    $this->actingAs($this->admin);

    $this->put(route('business.update'), businessPayload([
        'social_media' => ['instagram' => '@taller', 'facebook' => ''],
        'whatsapp' => '+54 9 11 1234-5678',
        'phone' => '+54 11 4444-5555',
        'street' => 'Av. San Martín 123',
        'city' => 'Rosario',
        'province' => 'santa_fe',
        'postal_code' => '2000',
    ]))->assertSessionHasNoErrors();

    $details = BusinessDetails::for(BusinessProfile::query()->sole());

    expect(BusinessProfile::query()->sole()->social_media['instagram'])->toBe('@taller')
        ->and(collect($details->blocks())->pluck('key')->all())->toBe(['address', 'contact'])
        ->and(collect($details->blocks(['address']))->first()['items'][0]['value'])->toBe('Av. San Martín 123, Rosario (2000), Santa Fe');
});

describe('tema de la empresa y tema por defecto', function () {
    $theme = ['base' => 'light', 'primary' => '#1D4ED8', 'secondary' => '#e0e7ff', 'background' => '#f8fafc', 'card' => '#ffffff', 'sidebar' => '#0f172a', 'sidebar_active' => '#1e3a8a'];

    test('activar el tema exige los colores y rechaza hex inválidos', function () use ($theme) {
        $this->actingAs($this->admin);

        $this->put(route('business.update'), businessPayload(['theme_enabled' => true]))->assertSessionHasErrors('theme');
        $this->put(route('business.update'), businessPayload(['theme_enabled' => true, 'theme' => [...$theme, 'primary' => 'azul']]))->assertSessionHasErrors('theme.primary');
        $this->put(route('business.update'), businessPayload(['theme_enabled' => true, 'theme' => [...$theme, 'base' => 'gris']]))->assertSessionHasErrors('theme.base');
        $this->put(route('business.update'), businessPayload(['theme_enabled' => true, 'theme' => [...$theme, 'card' => 'url(x)']]))->assertSessionHasErrors('theme.card');

        expect(BusinessProfile::query()->count())->toBe(0);
    });

    test('guarda el tema normalizado y el tema por defecto en settings', function () use ($theme) {
        $this->actingAs($this->admin);

        $this->put(route('business.update'), businessPayload(['theme_enabled' => true, 'theme' => $theme, 'default_theme' => 'brand']))
            ->assertSessionHasNoErrors();

        $profile = BusinessProfile::query()->sole();

        expect($profile->theme_enabled)->toBeTrue()
            ->and($profile->theme['primary'])->toBe('#1d4ed8')
            ->and(collect($profile->theme)->keys()->sort()->values()->all())->toBe(['background', 'base', 'card', 'primary', 'secondary', 'sidebar', 'sidebar_active'])
            ->and(AppSettings::instance()->get('appearance.default_theme'))->toBe('brand')
            ->and(Setting::query()->where('key', 'appearance.default_theme')->exists())->toBeTrue();
    });

    test('"brand" como tema por defecto exige el tema de la empresa activo', function () use ($theme) {
        $this->actingAs($this->admin);

        $this->put(route('business.update'), businessPayload(['theme_enabled' => false, 'theme' => $theme, 'default_theme' => 'brand']))
            ->assertSessionHasErrors('default_theme');
        $this->put(route('business.update'), businessPayload(['default_theme' => 'violeta']))->assertSessionHasErrors('default_theme');
    });

    test('desactivar el tema conserva los colores para volver a prenderlo', function () use ($theme) {
        $this->actingAs($this->admin);
        $this->put(route('business.update'), businessPayload(['theme_enabled' => true, 'theme' => $theme]));
        $this->put(route('business.update'), businessPayload(['theme_enabled' => false]));

        $profile = BusinessProfile::query()->sole();
        expect($profile->theme_enabled)->toBeFalse()->and($profile->theme['primary'])->toBe('#1d4ed8');
    });

    test('la vista previa calcula variables y advertencias sin guardar nada', function () use ($theme) {
        $this->actingAs($this->admin);

        $response = $this->postJson(route('business.theme-preview'), ['brand_color' => '#FFEE00', 'theme' => [...$theme, 'sidebar_active' => '#0f172a']])
            ->assertOk()
            ->assertJsonStructure(['brand' => ['light', 'dark'], 'theme' => ['variables' => ['--primary'], 'warnings']]);

        expect(collect($response->json('theme.warnings'))->pluck('code')->all())->toContain('sidebar_active')
            ->and(BusinessProfile::query()->count())->toBe(0);

        $this->postJson(route('business.theme-preview'), ['theme' => ['primary' => 'rojo']])->assertJsonValidationErrors('theme.primary');
    });
});
