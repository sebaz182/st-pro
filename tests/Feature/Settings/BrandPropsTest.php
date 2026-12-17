<?php

use App\Enums\PermissionName;
use App\Models\BusinessProfile;
use App\Models\User;
use App\Support\BrandTheme;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    seedPermissions();
});

function fullBusiness(array $overrides = []): BusinessProfile
{
    return BusinessProfile::factory()->create([
        'name' => 'Taller Pérez',
        'brand_color' => '#1d4ed8',
        'tax_id' => '20111111112',
        'email' => 'secreto@taller.com',
        'phone' => '+54 11 4444-5555',
        'street' => 'Calle Falsa 123',
        'created_by' => null,
        ...$overrides,
    ]);
}

test('un invitado en el login solo recibe nombre, logo y colores', function () {
    fullBusiness(['logo_path' => 'business/abc.png', 'logo_raster_path' => 'business/abc.png']);

    $this->get(route('login'))->assertInertia(function (Assert $page) {
        $props = $page->toArray()['props'];

        expect(array_keys($props['brand']))->toBe(['name', 'logo_url', 'favicon_url', 'light', 'dark', 'company', 'company_base', 'theme_enabled'])
            ->and($props['brand']['name'])->toBe('Taller Pérez')
            ->and($props['brand']['logo_url'])->toBe('/brand/logo/abc.png')
            ->and($props['brand']['light']['--primary'])->toStartWith('224.')
            ->and($props['brand']['company'])->toBeNull()
            ->and($props['auth'])->toBe(['user' => null, 'permissions' => []])
            ->and($props['modules'])->toBe(['agenda'])
            ->and($props['theme'])->toBe('system');

        $json = json_encode($props);
        expect($json)->not->toContain('20111111112')
            ->not->toContain('secreto@taller.com')
            ->not->toContain('4444-5555')
            ->not->toContain('Calle Falsa')
            ->not->toContain('created_by')
            ->not->toContain('business/abc.png');
    });
});

test('sin datos cargados usa el nombre por defecto y sin colores', function () {
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page
        ->where('brand.name', 'Mi servicio técnico')
        ->where('brand.light', null)
        ->where('brand.dark', null)
        ->where('brand.logo_url', null)
        ->where('brand.theme_enabled', false)
        ->where('name', 'Mi servicio técnico'));
});

test('con el tema de la empresa activo, brand trae sus variables y su base', function () {
    fullBusiness([
        'theme_enabled' => true,
        'theme' => ['base' => 'dark', 'primary' => '#38bdf8', 'secondary' => '#374151', 'background' => '#111827', 'card' => '#1f2937', 'sidebar' => '#0b1220', 'sidebar_active' => '#1f2937'],
    ]);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('brand.theme_enabled', true)
        ->where('brand.company_base', 'dark')
        ->where('brand.company', fn ($variables) => isset($variables['--background'], $variables['--sidebar-accent']))
        ->where('theme', 'brand'));
});

test('el usuario autenticado recibe sus permisos y los módulos activos, pero no datos sensibles del negocio', function () {
    fullBusiness();

    $this->actingAs(userWithPermissions([PermissionName::SettingsBusiness]))->get(route('dashboard'))->assertInertia(function (Assert $page) {
        $props = $page->toArray()['props'];

        expect($props['auth']['permissions'])->toBe(['settings.business'])
            ->and(json_encode($props))->not->toContain('20111111112')->not->toContain('secreto@taller.com');
    });
});

describe('app.blade.php', function () {
    test('imprime el bloque brand-theme con :root y .dark, el título y el favicon', function () {
        fullBusiness(['logo_path' => 'business/abc.png', 'logo_raster_path' => 'business/abc.png']);

        $html = $this->get(route('login'))->assertOk()->getContent();

        expect($html)->toContain('<style id="brand-theme">html:root{--primary:')
            ->toContain('html.dark{--primary:')
            ->not->toContain('html.theme-brand{')
            ->toContain('<title inertia>Taller Pérez</title>')
            ->toContain('<link rel="icon" href="/brand/logo/abc.png">')
            ->toContain('<html lang="es" class="">');
    });

    test('sin color de marca el bloque queda vacío y sin logo el favicon es el ícono neutro', function () {
        $html = $this->get(route('login'))->getContent();

        expect($html)->toContain('<style id="brand-theme"></style>')
            ->toContain('<link rel="icon" href="'.asset('favicon.svg').'">');
    });

    test('con el tema de la empresa activo imprime .theme-brand y la clase del tema sin parpadeo', function () {
        fullBusiness([
            'theme_enabled' => true,
            'theme' => ['base' => 'dark', 'primary' => '#38bdf8', 'secondary' => '#374151', 'background' => '#111827', 'card' => '#1f2937', 'sidebar' => '#0b1220', 'sidebar_active' => '#1f2937'],
        ]);
        $user = User::factory()->create(['theme' => 'brand']);

        $html = $this->actingAs($user)->get(route('dashboard'))->getContent();

        expect($html)->toContain('html.theme-brand{--background:')
            ->toContain('class="theme-brand dark"');
    });

    test('la clase del tema sale del usuario: dark, system (script) y brand apagado', function () {
        fullBusiness(['theme_enabled' => false]);

        $this->actingAs(User::factory()->create(['theme' => 'dark']))->get(route('dashboard'))->assertSee('class="dark"', false);
        $this->actingAs(User::factory()->create(['theme' => 'brand']))->get(route('dashboard'))
            ->assertDontSee('theme-brand"', false)
            ->assertSee('prefers-color-scheme: dark', false);
        $this->actingAs(User::factory()->create(['theme' => 'light']))->get(route('dashboard'))
            ->assertDontSee('prefers-color-scheme', false);
    });

    test('un invitado toma el tema de la cookie, y una cookie rara se ignora', function () {
        $this->withUnencryptedCookie('theme', 'dark')->get(route('login'))->assertSee('class="dark"', false);
        $this->withUnencryptedCookie('theme', '"><script>alert(1)</script>')->get(route('login'))
            ->assertDontSee('<script>alert(1)</script>', false);
    });

    test('el nombre del negocio sale escapado en el título y en las props', function () {
        fullBusiness(['name' => '</title><script>alert(1)</script>']);

        $html = $this->get(route('login'))->getContent();

        expect($html)->not->toContain('<script>alert(1)</script>')
            ->toContain('&lt;/title&gt;&lt;script&gt;');
    });

    test('un color de marca guardado con CSS adentro no llega al estilo', function () {
        fullBusiness(['brand_color' => '#1;}x{}']);

        $html = $this->get(route('login'))->getContent();

        expect($html)->toContain('<style id="brand-theme"></style>');
    });

    test('BrandTheme::css solo imprime valores con forma de variable HSL', function () {
        fullBusiness(['brand_color' => '#1d4ed8']);

        foreach (explode(';', preg_replace('/[{}]/', ';', BrandTheme::css())) as $declaration) {
            if (str_starts_with($declaration, '--')) {
                expect($declaration)->toMatch('/^--[a-z-]+:\d+(\.\d+)? \d+(\.\d+)?% \d+(\.\d+)?%$/');
            }
        }
    });
});
