<?php

use App\Models\BusinessProfile;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

test('el manifest lleva el nombre y el color del negocio y es público', function () {
    BusinessProfile::factory()->create(['name' => 'Taller Don Pepe SRL', 'brand_color' => '#c2410c']);

    $response = $this->get(route('pwa.manifest'))->assertOk();
    $manifest = $response->json();

    expect($response->headers->get('Content-Type'))->toContain('application/manifest+json')
        ->and($manifest['name'])->toBe('Taller Don Pepe SRL')
        ->and(mb_strlen($manifest['short_name']))->toBeLessThanOrEqual(12)
        ->and($manifest['theme_color'])->toBe('#c2410c')
        ->and($manifest['background_color'])->toBe('#ffffff')
        ->and($manifest['display'])->toBe('standalone')
        ->and($manifest['start_url'])->toBe('/dashboard')
        ->and($manifest['scope'])->toBe('/')
        ->and(collect($manifest['icons'])->pluck('sizes')->all())->toBe(['192x192', '512x512']);
});

test('sin color de marca usa un neutro', function () {
    BusinessProfile::factory()->create(['brand_color' => null]);

    expect($this->get(route('pwa.manifest'))->json('theme_color'))->toBe('#1f2937');
});

test('los íconos son PNG del tamaño pedido, también sin logo', function (int $size) {
    $response = $this->get(route('pwa.icon', $size))->assertOk();
    $image = getimagesizefromstring($response->getContent());

    expect($response->headers->get('Content-Type'))->toBe('image/png')
        ->and($image[0])->toBe($size)
        ->and($image[1])->toBe($size);
})->with([192, 512]);

test('otros tamaños dan 404', function () {
    $this->get('/pwa/icon-300.png')->assertNotFound();
    $this->get('/pwa/icon-abc.png')->assertNotFound();
});

test('el ícono sale del logo y se renueva al cambiar el logo', function () {
    $png = fn (int $r) => (function () use ($r) {
        $img = imagecreatetruecolor(80, 40);
        imagefill($img, 0, 0, imagecolorallocate($img, $r, 0, 0));
        ob_start();
        imagepng($img);

        return ob_get_clean();
    })();

    Storage::disk('local')->put('brand/logo-a.png', $png(200));
    BusinessProfile::factory()->create(['logo_path' => 'brand/logo-a.png', 'logo_raster_path' => 'brand/logo-a.png']);

    $first = $this->get(route('pwa.icon', 192))->getContent();
    $center = imagecolorat(imagecreatefromstring($first), 96, 96);

    expect(($center >> 16) & 0xFF)->toBe(200)
        ->and(Storage::disk('local')->exists('pwa/icon-192-logo-a.png'))->toBeTrue();

    Storage::disk('local')->put('brand/logo-b.png', $png(10));
    BusinessProfile::query()->update(['logo_raster_path' => 'brand/logo-b.png']);
    app()->forgetInstance(BusinessProfile::class);

    $second = $this->get(route('pwa.icon', 192))->getContent();

    expect(($c = imagecolorat(imagecreatefromstring($second), 96, 96)) >> 16 & 0xFF)->toBe(10)
        ->and(Storage::disk('local')->exists('pwa/icon-192-logo-a.png'))->toBeFalse()
        ->and(Storage::disk('local')->exists('pwa/icon-192-logo-b.png'))->toBeTrue();
});

test('el service worker y la página sin conexión existen y no guardan nada privado', function () {
    $sw = file_get_contents(public_path('sw.js'));

    expect(file_exists(public_path('offline.html')))->toBeTrue()
        ->and($sw)->toContain('/build/assets/')
        ->and($sw)->toContain('offline.html')
        ->and($sw)->toContain("request.method !== 'GET'")
        ->and($sw)->not->toContain('/api')
        ->and($sw)->not->toContain('/r/');
});

test('el layout enlaza el manifest, el color y el ícono', function () {
    $html = $this->actingAs(User::factory()->create())->get('/dashboard')->getContent();

    expect($html)->toContain('rel="manifest"')->toContain('manifest.webmanifest')
        ->toContain('name="theme-color"')->toContain('apple-touch-icon');
});
