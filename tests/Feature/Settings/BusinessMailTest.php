<?php

use App\Models\BusinessProfile;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\UserInvitationNotification;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    config(['app.url' => 'https://taller.example.com', 'app.name' => 'ST Pro Producto']);
    $this->user = User::factory()->create(['name' => 'Ana', 'email' => 'ana@example.com']);
});

function notificationMails(User $user, array $notifications = []): array
{
    $notifications = $notifications ?: [
        new UserInvitationNotification('token-de-prueba'),
        new ResetPasswordNotification('token-de-prueba'),
        new EmailChangedNotification('Ana', 'nuevo@example.com', CarbonImmutable::now()),
    ];

    return array_map(function ($notification) use ($user): array {
        /** @var MailMessage $message */
        $message = $notification->toMail($user);

        return [
            'subject' => $message->subject,
            'html' => (string) $message->render(),
            'text' => (string) app(Markdown::class)->renderText($message->markdown, $message->data()),
        ];
    }, $notifications);
}

test('los tres mails de Seguridad llevan el nombre del negocio, el logo, el contacto y el saludo, nunca APP_NAME', function () {
    $business = BusinessProfile::factory()->create([
        'name' => 'Taller Pérez',
        'brand_color' => '#1d4ed8',
        'street' => 'Av. San Martín 123',
        'city' => 'Rosario',
        'phone' => '+54 341 555-1234',
    ]);
    $logo = Str::random(40).'.png';
    $business->forceFill(['logo_path' => "business/{$logo}", 'logo_raster_path' => "business/{$logo}"])->save();

    foreach (notificationMails($this->user) as $mail) {
        expect($mail['subject'])->toContain('Taller Pérez')->not->toContain('ST Pro Producto')
            ->and($mail['html'])->toContain("https://taller.example.com/brand/logo/{$logo}")
            ->toContain('alt="Taller Pérez"')
            ->toContain('Av. San Martín 123, Rosario')
            ->toContain('+54 341 555-1234')
            ->toContain('Saludos,')
            ->not->toContain('ST Pro Producto')
            ->not->toContain('Laravel')
            ->and($mail['text'])->toContain('Taller Pérez')->not->toContain('ST Pro Producto');
    }
});

test('el botón del mail usa el color de marca ajustado para contraste', function () {
    BusinessProfile::factory()->create(['brand_color' => '#1d4ed8']);

    $html = notificationMails($this->user, [new ResetPasswordNotification('token')])[0]['html'];

    expect($html)->toContain('background-color: #1d4ed8')->toContain('color: #ffffff');

    BusinessProfile::query()->update(['brand_color' => '#ffee00']);
    app()->forgetInstance(BusinessProfile::class);

    $yellow = notificationMails($this->user, [new ResetPasswordNotification('token')])[0]['html'];

    // Too light to carry white text over white: darkened, never the raw yellow.
    expect($yellow)->toContain('background-color: #')->not->toContain('background-color: #ffee00');
});

test('sin datos de contacto no imprime rótulos vacíos ni logo, y con SVG sin PNG muestra el nombre en texto', function () {
    BusinessProfile::factory()->create([
        'name' => 'Taller Pérez', 'legal_name' => null, 'tax_id' => null, 'tax_condition' => null, 'street' => null, 'city' => null,
        'province' => null, 'postal_code' => null, 'phone' => null, 'whatsapp' => null, 'email' => null, 'website' => null,
        'social_media' => null, 'opening_hours_text' => null,
    ]);

    foreach (notificationMails($this->user) as $mail) {
        expect($mail['html'])->toContain('Taller Pérez')
            ->not->toContain('<img')
            ->not->toContain('Teléfono')
            ->not->toContain('WhatsApp')
            ->not->toContain('Correo electrónico:')
            ->not->toContain('CUIT');
    }

    BusinessProfile::query()->first()->forceFill(['logo_path' => 'business/'.Str::random(40).'.svg', 'logo_raster_path' => null])->save();

    foreach (notificationMails($this->user) as $mail) {
        expect($mail['html'])->not->toContain('<img');
    }
});

test('el nombre del negocio con Markdown o HTML sale escapado', function () {
    BusinessProfile::factory()->create(['name' => '[Click](https://evil.example.com) <b>x</b> *a*']);

    foreach (notificationMails($this->user) as $mail) {
        expect($mail['html'])->not->toContain('href="https://evil.example.com"')->not->toContain('<b>x</b>');
    }
});

test('el nombre se resuelve al armar el mail, no al encolar la notificación', function () {
    BusinessProfile::factory()->create(['name' => 'Nombre Viejo']);
    $notification = new ResetPasswordNotification('token');

    // Between queueing and sending the business is renamed (the worker is a new job).
    BusinessProfile::query()->update(['name' => 'Nombre Nuevo']);
    app()->forgetInstance(BusinessProfile::class);

    expect(notificationMails($this->user, [$notification])[0]['subject'])->toContain('Nombre Nuevo');
});

test('sin negocio cargado usa el nombre por defecto y no el del producto', function () {
    foreach (notificationMails($this->user) as $mail) {
        expect($mail['subject'])->toContain('Mi servicio técnico')->not->toContain('ST Pro Producto');
    }
});

describe('remitente', function () {
    function sentMessage(): Email
    {
        Mail::raw('hola', fn ($message) => $message->to('cliente@example.com')->from('noreply@st-pro.test', 'ST Pro Producto')->subject('Prueba'));

        return collect(Mail::mailer('array')->getSymfonyTransport()->messages())->last()->getOriginalMessage();
    }

    test('el nombre del remitente es el del negocio y las respuestas van a su mail, con la dirección SMTP intacta', function () {
        BusinessProfile::factory()->create(['name' => 'Taller Pérez', 'email' => 'contacto@taller.com']);

        $message = sentMessage();

        expect($message->getFrom()[0]->getName())->toBe('Taller Pérez')
            ->and($message->getFrom()[0]->getAddress())->toBe('noreply@st-pro.test')
            ->and($message->getReplyTo()[0]->getAddress())->toBe('contacto@taller.com');
    });

    test('sin mail de contacto no hay Reply-To', function () {
        BusinessProfile::factory()->create(['name' => 'Taller Pérez', 'email' => null]);

        $message = sentMessage();

        expect($message->getFrom()[0]->getName())->toBe('Taller Pérez')->and($message->getReplyTo())->toBe([]);
    });

    test('no pisa un Reply-To que ya traía el mail', function () {
        BusinessProfile::factory()->create(['email' => 'contacto@taller.com']);

        Mail::raw('hola', fn ($message) => $message->to('cliente@example.com')->from('noreply@st-pro.test')->replyTo('otro@example.com'));
        $message = collect(Mail::mailer('array')->getSymfonyTransport()->messages())->last()->getOriginalMessage();

        expect($message->getReplyTo()[0]->getAddress())->toBe('otro@example.com');
    });
});
