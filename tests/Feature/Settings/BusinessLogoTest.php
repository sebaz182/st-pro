<?php

use App\Enums\PermissionName;
use App\Models\BusinessProfile;
use App\Support\BrandTheme;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    Storage::fake('local');
    $this->admin = userWithPermissions([PermissionName::SettingsBusiness]);
    $this->actingAs($this->admin);
});

function dirtySvg(): string
{
    return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="100" height="100" onload="alert(1)">'
        .'<script>alert(1)</script><image xlink:href="https://evil.example.com/x.png" href="https://evil.example.com/x.png"/>'
        .'<rect width="100" height="100" fill="#f00"/></svg>';
}

function storedFiles(): array
{
    return Storage::disk('local')->allFiles('business');
}

test('un PNG grande se guarda recodificado con el lado mayor en 1024 px', function () {
    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('logo.png', 3000, 1500)])
        ->assertRedirect(route('business.edit'))
        ->assertSessionHasNoErrors();

    $profile = BusinessProfile::query()->sole();

    expect($profile->logo_path)->toEndWith('.png')
        ->and($profile->logo_raster_path)->toBe($profile->logo_path)
        ->and($profile->name)->toBe('Mi servicio técnico');

    [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($profile->logo_path));
    expect([$width, $height])->toBe([1024, 512]);
});

test('un JPG se guarda como JPG', function () {
    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('logo.jpg', 300, 300)])->assertSessionHasNoErrors();

    expect(BusinessProfile::query()->sole()->logo_path)->toEndWith('.jpg');
});

test('un SVG con script, handlers y referencias remotas se guarda saneado', function () {
    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->createWithContent('logo.svg', dirtySvg())])
        ->assertSessionHasNoErrors();

    $profile = BusinessProfile::query()->sole();
    $svg = Storage::disk('local')->get($profile->logo_path);

    expect($profile->logo_path)->toEndWith('.svg')
        ->and($profile->logo_raster_path)->toBeNull()
        ->and($svg)->toContain('<rect')
        ->not->toContain('<script')
        ->not->toContain('onload')
        ->not->toContain('evil.example.com');
});

test('un SVG con su versión PNG guarda las dos y el favicon sale del PNG', function () {
    $this->post(route('business.logo.store'), [
        'logo' => UploadedFile::fake()->createWithContent('logo.svg', dirtySvg()),
        'logo_raster' => UploadedFile::fake()->image('logo.png', 512, 512),
    ])->assertSessionHasNoErrors();

    $profile = BusinessProfile::query()->sole();

    expect($profile->logo_raster_path)->toEndWith('.png')
        ->and($profile->logo_raster_path)->not->toBe($profile->logo_path)
        ->and(storedFiles())->toHaveCount(2)
        ->and(BrandTheme::props()['favicon_url'])->toBe($profile->logoRasterUrl());
});

test('archivos falsos se rechazan y no dejan nada guardado', function (string $name, string $content) {
    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->createWithContent($name, $content)])
        ->assertSessionHasErrors('logo');

    expect(BusinessProfile::query()->count())->toBe(0)->and(storedFiles())->toBe([]);
})->with([
    'php renombrado a png' => ['logo.png', '<?php echo "hola"; ?>'],
    'svg inválido' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect></svg>'],
    'texto cualquiera' => ['logo.svg', 'hola'],
    'ejecutable' => ['logo.exe', 'MZ'],
    'html con extensión de imagen' => ['logo.jpg', '<html><script>alert(1)</script></html>'],
]);

test('el logo es obligatorio y la versión PNG solo vale junto con un SVG', function () {
    $this->post(route('business.logo.store'), [])->assertSessionHasErrors('logo');

    $this->post(route('business.logo.store'), [
        'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        'logo_raster' => UploadedFile::fake()->image('otro.png', 512, 512),
    ])->assertSessionHasErrors('logo_raster');
});

test('rechaza imágenes demasiado chicas, demasiado grandes o pesadas', function () {
    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('logo.png', 32, 32)])->assertSessionHasErrors('logo');
    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('logo.png', 4100, 64)])->assertSessionHasErrors('logo');
    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('logo.png', 200, 200)->size(2048)])->assertSessionHasErrors('logo');

    expect(storedFiles())->toBe([]);
});

test('reemplazar el logo borra el archivo anterior y quitarlo borra todo y lo registra', function () {
    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('a.png', 200, 200)]);
    $first = BusinessProfile::query()->sole()->logo_path;

    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('b.jpg', 200, 200)]);
    $second = BusinessProfile::query()->sole()->logo_path;

    expect($second)->not->toBe($first);
    Storage::disk('local')->assertMissing($first);
    Storage::disk('local')->assertExists($second);

    $this->delete(route('business.logo.destroy'))->assertRedirect(route('business.edit'))->assertSessionHas('success');

    $profile = BusinessProfile::query()->sole();
    expect($profile->logo_path)->toBeNull()->and($profile->logo_raster_path)->toBeNull()->and(storedFiles())->toBe([])
        ->and(Activity::query()->where('log_name', 'settings')->where('subject_type', 'business_profile')->count())->toBeGreaterThanOrEqual(3);
});

test('guardar los datos del negocio no toca el logo', function () {
    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('a.png', 200, 200)]);
    $path = BusinessProfile::query()->sole()->logo_path;

    $this->put(route('business.update'), ['name' => 'Taller', 'timezone' => 'UTC', 'currency_code' => 'ARS', 'currency_symbol' => '$', 'logo_path' => 'otro/archivo.png'])
        ->assertSessionHasNoErrors();

    expect(BusinessProfile::query()->sole()->logo_path)->toBe($path);
});

describe('servido público', function () {
    test('responde con caché inmutable, nosniff y CSP aun sin sesión', function () {
        $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->createWithContent('logo.svg', dirtySvg())]);
        $profile = BusinessProfile::query()->sole();
        auth()->logout();

        $response = $this->get($profile->logoUrl())->assertOk();

        expect($profile->logoUrl())->toMatch('#^/brand/logo/[A-Za-z0-9]{40}\.svg$#')
            ->and($response->headers->get('Content-Type'))->toBe('image/svg+xml')
            ->and($response->headers->get('Cache-Control'))->toContain('immutable')->toContain('max-age=31536000')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($response->headers->get('Content-Security-Policy'))->toContain('sandbox')
            ->and($response->getContent())->not->toContain('<script');
    });

    test('la URL absoluta para mails sale de APP_URL', function () {
        config(['app.url' => 'https://taller.example.com']);
        $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('a.png', 200, 200)]);

        expect(BusinessProfile::query()->sole()->logoUrl(true))->toStartWith('https://taller.example.com/brand/logo/');
    });

    test('solo sirve archivos que son el logo actual', function () {
        $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('a.png', 200, 200)]);
        $old = basename(BusinessProfile::query()->sole()->logo_path);
        Storage::disk('local')->put('business/secreto.png', 'x');
        Storage::disk('local')->put('otro.png', 'x');

        $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('b.png', 200, 200)]);

        $this->get("/brand/logo/{$old}")->assertNotFound();
        $this->get('/brand/logo/secreto.png')->assertNotFound();
        $this->get('/brand/logo/otro.png')->assertNotFound();
        $this->get('/brand/logo/..%2F..%2F.env')->assertNotFound();
        $this->get('/brand/logo/logo.php')->assertNotFound();
    });
});
