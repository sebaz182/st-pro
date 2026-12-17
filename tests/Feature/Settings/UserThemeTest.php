<?php

use App\Models\BusinessProfile;
use App\Models\User;
use App\Support\AppSettings;
use App\Support\BrandTheme;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    config(['inertia.testing.ensure_pages_exist' => false]);
});

function companyTheme(bool $enabled = true): BusinessProfile
{
    return BusinessProfile::factory()->create([
        'theme_enabled' => $enabled,
        'theme' => ['base' => 'dark', 'primary' => '#38bdf8', 'secondary' => '#374151', 'background' => '#111827', 'card' => '#1f2937', 'sidebar' => '#0b1220', 'sidebar_active' => '#1f2937'],
    ]);
}

test('guarda el tema en users.theme y pone la cookie legible por JavaScript y sin cifrar', function (string $theme) {
    $user = User::factory()->create();
    $this->actingAs($user);
    $activities = Activity::query()->count();

    $response = $this->put(route('appearance.update'), ['theme' => $theme]);

    $response->assertRedirect()->assertSessionHasNoErrors()->assertCookie('theme', $theme, false);

    $cookie = $response->getCookie('theme', false);
    expect($user->fresh()->theme)->toBe($theme)
        ->and($cookie->isHttpOnly())->toBeFalse()
        ->and($cookie->getSameSite())->toBe('lax')
        ->and($cookie->getValue())->toBe($theme)
        ->and(Activity::query()->count())->toBe($activities);
})->with(['light', 'dark', 'system']);

test('"brand" se acepta con el tema de la empresa activo', function () {
    companyTheme();
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('appearance.update'), ['theme' => 'brand'])->assertSessionHasNoErrors()->assertCookie('theme', 'brand', false);

    expect($user->fresh()->theme)->toBe('brand');
});

test('"brand" se rechaza si el tema de la empresa no está activo', function () {
    companyTheme(enabled: false);
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('appearance.update'), ['theme' => 'brand'])
        ->assertSessionHasErrors(['theme' => 'El tema de la empresa no está activo.'])
        ->assertCookieMissing('theme');

    expect($user->fresh()->theme)->toBeNull();

    // Without any business row it is off as well.
    BusinessProfile::query()->delete();
    $this->put(route('appearance.update'), ['theme' => 'brand'])->assertSessionHasErrors('theme');
});

test('valores inválidos y sesión', function () {
    $user = User::factory()->create();

    $this->put(route('appearance.update'), ['theme' => 'dark'])->assertRedirect(route('login'));

    $this->actingAs($user);
    $this->put(route('appearance.update'), ['theme' => 'violeta'])->assertSessionHasErrors('theme');
    $this->put(route('appearance.update'), [])->assertSessionHasErrors('theme');
    $this->put(route('appearance.update'), ['theme' => ['dark']])->assertSessionHasErrors('theme');

    expect($user->fresh()->theme)->toBeNull();
});

test('un usuario solo cambia su propio tema', function () {
    $other = User::factory()->create(['theme' => 'light']);
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('appearance.update'), ['theme' => 'dark', 'id' => $other->id, 'user_id' => $other->id]);

    expect($other->fresh()->theme)->toBe('light')->and($user->fresh()->theme)->toBe('dark');
});

test('la pantalla de apariencia ofrece los cuatro temas y marca el de la empresa como no disponible si está apagado', function () {
    $user = User::factory()->create(['theme' => 'dark']);

    $this->actingAs($user)->get(route('appearance'))->assertInertia(fn (Assert $page) => $page
        ->where('theme', 'dark')
        ->where('chosen', 'dark')
        ->has('themes', 4)
        ->where('themes.3', ['value' => 'brand', 'label' => 'Tema de la empresa', 'available' => false]));

    companyTheme();

    $this->get(route('appearance'))->assertInertia(fn (Assert $page) => $page->where('themes.3.available', true));
});

describe('tema efectivo', function () {
    test('sin nada elegido y sin tema de la empresa es "system"', function () {
        expect(BrandTheme::effectiveTheme(User::factory()->make()))->toBe('system');
    });

    test('sin nada elegido y con el tema de la empresa activo es "brand"', function () {
        companyTheme();

        expect(BrandTheme::effectiveTheme(User::factory()->make()))->toBe('brand');
    });

    test('el tema del usuario manda sobre el default', function () {
        companyTheme();
        AppSettings::instance()->set('appearance.default_theme', 'dark');

        expect(BrandTheme::effectiveTheme(User::factory()->make(['theme' => 'light'])))->toBe('light')
            ->and(BrandTheme::effectiveTheme(User::factory()->make()))->toBe('dark');
    });

    test('si tenía "brand" y la empresa lo desactivó, pasa al default sin error', function () {
        $business = companyTheme();
        $user = User::factory()->create(['theme' => 'brand']);
        $this->actingAs($user);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('theme', 'brand'));

        $business->update(['theme_enabled' => false]);

        $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('theme', 'system'));

        AppSettings::instance()->set('appearance.default_theme', 'dark');
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('theme', 'dark'));
    });

    test('un default "brand" guardado se ignora si el tema de la empresa se apagó', function () {
        $business = companyTheme();
        AppSettings::instance()->set('appearance.default_theme', 'brand');

        expect(BrandTheme::defaultTheme())->toBe('brand');

        $business->update(['theme_enabled' => false]);

        expect(BrandTheme::defaultTheme())->toBe('system');
    });

    test('un valor guardado inválido en users.theme se ignora', function () {
        expect(BrandTheme::effectiveTheme(User::factory()->make(['theme' => 'neon'])))->toBe('system');
    });

    test('un invitado usa la cookie solo si trae un valor válido', function () {
        expect(BrandTheme::effectiveTheme(null, 'dark'))->toBe('dark')
            ->and(BrandTheme::effectiveTheme(null, '<script>'))->toBe('system')
            ->and(BrandTheme::effectiveTheme(null, 'brand'))->toBe('system')
            ->and(BrandTheme::effectiveTheme(null, null))->toBe('system');
    });
});
