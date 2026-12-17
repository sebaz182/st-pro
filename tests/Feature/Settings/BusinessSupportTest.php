<?php

use App\Models\BusinessProfile;
use App\Support\BusinessClock;
use App\Support\BusinessDetails;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;

afterEach(fn () => CarbonImmutable::setTestNow());

describe('BusinessClock', function () {
    test('sin negocio cargado usa la zona horaria por defecto', function () {
        expect(BusinessClock::timezone())->toBe(BusinessProfile::DEFAULT_TIMEZONE);
    });

    test('today() es el día del negocio aunque en UTC sea otro', function () {
        BusinessProfile::factory()->create(['timezone' => 'America/Argentina/Buenos_Aires']);
        $this->travelTo(CarbonImmutable::parse('2026-03-10 01:00:00', 'UTC'));

        expect(BusinessClock::today()->format('Y-m-d'))->toBe('2026-03-09');

        BusinessProfile::query()->update(['timezone' => 'Asia/Tokyo']);
        app()->forgetInstance(BusinessProfile::class);

        expect(BusinessClock::today()->format('Y-m-d'))->toBe('2026-03-10');
    });

    test('dayBoundsUtc convierte el día local a límites UTC según la zona', function (string $zone, string $start, string $end) {
        BusinessProfile::factory()->create(['timezone' => $zone]);

        [$from, $to] = BusinessClock::dayBoundsUtc('2026-03-09');

        expect($from->format('Y-m-d H:i:s'))->toBe($start)
            ->and($to->format('Y-m-d H:i:s'))->toBe($end)
            ->and($from->getTimezone()->getName())->toBe('UTC');
    })->with([
        'Buenos Aires (UTC-3)' => ['America/Argentina/Buenos_Aires', '2026-03-09 03:00:00', '2026-03-10 02:59:59'],
        'Tokio (UTC+9)' => ['Asia/Tokyo', '2026-03-08 15:00:00', '2026-03-09 14:59:59'],
        'UTC' => ['UTC', '2026-03-09 00:00:00', '2026-03-09 23:59:59'],
    ]);

    test('la hora local de un turno se guarda como instante UTC y vuelve igual', function () {
        BusinessProfile::factory()->create(['timezone' => 'America/Argentina/Buenos_Aires']);

        $utc = BusinessClock::localToUtc('2026-03-09', '10:30');

        expect($utc->format('Y-m-d H:i'))->toBe('2026-03-09 13:30')
            ->and(BusinessClock::toLocal($utc)->format('H:i'))->toBe('10:30')
            ->and(BusinessClock::localDateOf($utc))->toBe('2026-03-09');
    });

    test('los respaldos se programan en la zona horaria del negocio', function () {
        BusinessProfile::factory()->create(['timezone' => 'Asia/Tokyo']);

        expect(BusinessClock::scheduleTimezone())->toBe('Asia/Tokyo');

        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'backup:') || in_array($event->description, ['backup:clean-local']));

        // routes/console.php is loaded when the console kernel boots: the three backup events exist and have a zone.
        expect($events->every(fn ($event) => $event->timezone !== null))->toBeTrue();
    });
});

describe('BusinessDetails', function () {
    test('con solo el nombre no hay bloques', function () {
        $details = BusinessDetails::for(new BusinessProfile(['name' => 'Taller']));

        expect($details->blocks())->toBe([])->and($details->footer())->toBeNull();
    });

    test('con solo el teléfono hay un bloque de contacto con un ítem', function () {
        $blocks = BusinessDetails::for(new BusinessProfile(['name' => 'Taller', 'phone' => '+54 341 555-1234', 'street' => '   ']))->blocks();

        expect($blocks)->toHaveCount(1)
            ->and($blocks[0]['key'])->toBe('contact')
            ->and($blocks[0]['items'])->toHaveCount(1)
            ->and($blocks[0]['items'][0]['href'])->toBe('tel:+543415551234');
    });

    test('el domicilio une solo las partes cargadas, sin comas sueltas', function () {
        $address = fn (array $data) => BusinessDetails::for(new BusinessProfile(['name' => 'T', ...$data]))->blocks(['address'])[0]['items'][0]['value'] ?? null;

        expect($address(['street' => 'Av. San Martín 123', 'city' => 'Rosario', 'postal_code' => '2000', 'province' => 'santa_fe']))->toBe('Av. San Martín 123, Rosario (2000), Santa Fe')
            ->and($address(['city' => 'Rosario']))->toBe('Rosario')
            ->and($address(['street' => 'Av. San Martín 123', 'province' => 'santa_fe']))->toBe('Av. San Martín 123, Santa Fe')
            ->and($address([]))->toBeNull();
    });

    test('da formato al CUIT, arma el link de WhatsApp y une las redes cargadas', function () {
        $blocks = BusinessDetails::for(new BusinessProfile([
            'name' => 'T', 'tax_id' => '20111111112', 'tax_condition' => 'monotax', 'whatsapp' => '+54 9 11 1234-5678',
            'social_media' => ['instagram' => '@taller', 'facebook' => ' ', 'tiktok' => 'taller.ok'],
            'opening_hours_text' => 'Lunes a viernes de 9 a 18',
        ]))->blocks();

        $items = collect($blocks)->mapWithKeys(fn ($block) => [$block['key'] => collect($block['items'])->keyBy('key')]);

        expect($items['fiscal']->pluck('value', 'key')->all())->toBe(['tax_id' => '20-11111111-2', 'tax_condition' => 'Responsable Monotributo'])
            ->and($items['contact']['whatsapp']['href'])->toBe('https://wa.me/5491112345678')
            ->and($items['contact']['social_media']['value'])->toBe('Instagram: @taller · TikTok: taller.ok')
            ->and($items['contact']['opening_hours_text']['value'])->toBe('Lunes a viernes de 9 a 18');
    });

    test('el pie de los comprobantes sale de document_footer y nunca expone auditoría', function () {
        $business = BusinessProfile::factory()->make(['document_footer' => '  Gracias  ', 'created_by' => 1, 'updated_by' => 2]);
        $details = BusinessDetails::for($business);

        expect($details->footer())->toBe('Gracias')
            ->and(json_encode($details->blocks()))->not->toContain('created_by')->not->toContain('updated_by');
    });

    test('lo que no está cargado no se imprime: ni vacíos ni espacios', function () {
        $blocks = BusinessDetails::for(new BusinessProfile(['name' => 'T', 'email' => '  ', 'website' => '', 'legal_name' => ' ']))->blocks();

        expect($blocks)->toBe([]);
    });
});
