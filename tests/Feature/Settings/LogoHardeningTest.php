<?php

use App\Enums\PermissionName;
use App\Models\BusinessProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    seedPermissions();
    Storage::fake('local');
    $this->actingAs(userWithPermissions([PermissionName::SettingsBusiness]));
});

function uploadSvg($test, string $svg)
{
    return $test->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->createWithContent('logo.svg', $svg)]);
}

function storedSvg(): string
{
    return Storage::disk('local')->get(BusinessProfile::query()->sole()->logo_path);
}

test('SVG con XXE o bomba de entidades se rechaza y no guarda nada', function (string $svg) {
    uploadSvg($this, $svg)->assertSessionHasErrors('logo');

    expect(BusinessProfile::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles('business'))->toBe([]);
})->with([
    'xxe' => ['<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><text>&xxe;</text></svg>'],
    'bomba de entidades' => ['<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;&a;&a;"><!ENTITY c "&b;&b;&b;&b;&b;&b;&b;&b;&b;&b;">]><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><text>&c;</text></svg>'],
]);

test('foreignObject y href con javascript: se eliminan', function (string $svg) {
    uploadSvg($this, $svg)->assertSessionHasNoErrors();

    expect(storedSvg())->not->toContain('foreignObject')->not->toContain('javascript')->not->toContain('<script')
        ->and(storedSvg())->toContain('<rect');
})->with([
    'foreignObject' => ['<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><foreignObject><div xmlns="http://www.w3.org/1999/xhtml"><script>alert(1)</script></div></foreignObject><rect width="5" height="5"/></svg>'],
    'href' => ['<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><a href="javascript:alert(1)"><rect width="5" height="5"/></a></svg>'],
    'xlink:href' => ['<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="10" height="10"><a xlink:href="javascript:alert(1)"><rect width="5" height="5"/></a></svg>'],
    'codificado' => ['<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><a href="&#106;avascript:alert(1)"><rect width="5" height="5"/></a></svg>'],
]);

test('@import, url() remoto y style con url(javascript:) se eliminan', function (string $svg) {
    uploadSvg($this, $svg)->assertSessionHasNoErrors();

    expect(storedSvg())->not->toContain('@import')->not->toContain('<style')->not->toContain('evil.example.com')->not->toContain('javascript')
        ->and(storedSvg())->toContain('<rect');
})->with([
    'import' => ['<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><style>@import url(https://evil.example.com/x.css);</style><rect width="5" height="5"/></svg>'],
    'url remoto' => ['<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><style>rect{fill:url(https://evil.example.com/x.svg#a)}</style><rect width="5" height="5"/></svg>'],
    'url javascript' => ['<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><style>rect{background:url(javascript:alert(1))}</style><rect width="5" height="5"/></svg>'],
    'atributo style' => ['<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="5" height="5" style="fill:url(https://evil.example.com/x.svg#a)"/></svg>'],
]);

test('un PNG con payload PHP al final se recodifica y el payload no queda guardado', function () {
    $png = UploadedFile::fake()->image('x.png', 200, 200);
    $bytes = file_get_contents($png->getRealPath()).'<?php system($_GET["c"]); ?>';

    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->createWithContent('logo.png', $bytes)])
        ->assertSessionHasNoErrors();

    expect(Storage::disk('local')->get(BusinessProfile::query()->sole()->logo_path))->not->toContain('<?php')->not->toContain('system(');

    // As the PNG companion of an SVG.
    $this->post(route('business.logo.store'), [
        'logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="5" height="5"/></svg>'),
        'logo_raster' => UploadedFile::fake()->createWithContent('logo.png', $bytes),
    ])->assertSessionHasNoErrors();

    expect(Storage::disk('local')->get(BusinessProfile::query()->sole()->logo_raster_path))->not->toContain('<?php');
});

test('rutas con traversal o nombres de un logo viejo dan 404', function () {
    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('a.png', 200, 200)]);
    $old = basename(BusinessProfile::query()->sole()->logo_path);
    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('b.png', 200, 200)]);

    $this->get('/brand/logo/..%2F..%2F.env')->assertNotFound();
    $this->get("/brand/logo/{$old}")->assertNotFound();
});
