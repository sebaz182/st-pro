<?php

use App\Actions\WorkOrders\BuildIntakeReceiptSnapshot;
use App\Actions\WorkOrders\CreateWorkOrder;
use App\Actions\WorkOrders\GenerateIntakeReceipt;
use App\Enums\ActivityLog;
use App\Enums\DocumentKind;
use App\Enums\PermissionName as P;
use App\Models\Client;
use App\Models\Document;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\AppSettings;
use App\Support\AppUrl;
use App\Support\QrCode;
use chillerlan\QRCode\QRCode as QrReader;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
    $this->order = app(CreateWorkOrder::class)->handle($this->admin, intakePayload(Client::factory()->create(['name' => 'Ana Pérez']), null, [
        'device_password' => 'S3cretaXYZ',
        'device_password_type' => 'password',
    ]));
    $this->document = $this->order->latestDocument(DocumentKind::IntakeReceipt);
});

/**
 * HTML the PDF is made from (the compressed PDF cannot be read in a test).
 */
function receiptHtml(WorkOrder $order, Document $document): string
{
    return view('documents.intake-receipt', app(GenerateIntakeReceipt::class)->viewData($order, $document->snapshot))->render();
}

test('al ingresar se guarda el comprobante con su SHA-256, tamaño y snapshot', function () {
    $disk = Storage::disk('local');

    expect($this->document)->not->toBeNull()
        ->and($this->document->type)->toBe(DocumentKind::IntakeReceipt)
        ->and($this->document->created_by)->toBe($this->admin->id)
        ->and($this->document->path)->toStartWith('documents/work-orders/'.$this->order->id.'/')
        ->and($this->document->path)->toEndWith('.pdf');

    $contents = $disk->get($this->document->path);

    expect($contents)->toStartWith('%PDF')
        ->and(hash('sha256', $contents))->toBe($this->document->sha256)
        ->and(strlen($contents))->toBe($this->document->size)
        ->and($this->document->snapshot['order']['code'])->toBe($this->order->code)
        ->and($this->document->snapshot['client']['name'])->toBe('Ana Pérez');
});

test('el documento es inmutable', function () {
    expect(fn () => $this->document->update(['size' => 1]))->toThrow(LogicException::class)
        ->and(fn () => $this->document->delete())->toThrow(LogicException::class);
});

test('si falla la generación del PDF no queda la orden ni se pierde el número', function () {
    $this->mock(GenerateIntakeReceipt::class)->shouldReceive('handle')->andThrow(new RuntimeException('boom'));

    expect(fn () => app(CreateWorkOrder::class)->handle($this->admin, intakePayload(Client::factory()->create())))
        ->toThrow(RuntimeException::class);

    expect(WorkOrder::query()->count())->toBe(1);

    $this->app->forgetInstance(GenerateIntakeReceipt::class);
    $next = app(CreateWorkOrder::class)->handle($this->admin, intakePayload(Client::factory()->create()));

    expect($next->number)->toBe(2);
});

test('el snapshot y el PDF no llevan la contraseña, el código de retiro ni el token', function () {
    $json = json_encode($this->document->snapshot);
    $html = receiptHtml($this->order, $this->document);

    expect($json)->not->toContain('S3cretaXYZ')
        ->not->toContain($this->order->pickup_code)
        ->not->toContain($this->order->public_token)
        ->and($html)->not->toContain('S3cretaXYZ')
        ->and($this->document->snapshot['password_informed'])->toBeTrue()
        ->and(Storage::disk('local')->get($this->document->path))->not->toContain('S3cretaXYZ');

    // The row in the database too.
    expect(json_encode(Document::query()->find($this->document->id)->getAttributes()))->not->toContain('S3cretaXYZ');
});

test('el código de retiro sale una sola vez y solo en la copia del cliente', function () {
    $html = receiptHtml($this->order, $this->document);
    $client = explode('Copia del taller', $html)[0];
    $workshop = explode('Copia del taller', $html)[1];

    expect(substr_count($html, $this->order->pickup_code))->toBe(1)
        ->and($client)->toContain($this->order->pickup_code)
        ->and($workshop)->not->toContain($this->order->pickup_code)
        ->and($client)->toContain('Copia del cliente')
        ->and($workshop)->toContain('Firma del cliente')
        ->and($client)->not->toContain('Firma del cliente');
});

test('sin código de retiro configurado la copia del cliente no lo muestra', function () {
    AppSettings::instance()->set('workshop.pickup_code_enabled', false);
    $order = app(CreateWorkOrder::class)->handle($this->admin, intakePayload(Client::factory()->create()));

    expect($order->pickup_code)->toBeNull()
        ->and(receiptHtml($order, $order->latestDocument(DocumentKind::IntakeReceipt)))->not->toContain('Código de retiro');
});

test('los QR codifican la URL pública con el token y la interna con el número', function () {
    $public = AppUrl::route('public-status.show', ['token' => $this->order->public_token]);
    $internal = AppUrl::route('work-orders.short', ['number' => $this->order->number]);

    // The decoder of the test library misses some random tokens (about 1 in 300),
    // so the round trip uses a fixed token; the URL with the real one is checked above.
    $fixedPublic = AppUrl::route('public-status.show', ['token' => 'Qm9yZGUtZGUtcHJ1ZWJhLWZpam8tcGFyYS1lbC1RUg']);

    expect($public)->toContain('/r/'.$this->order->public_token)
        ->and($internal)->toEndWith('/ot/'.$this->order->number)
        ->and((new QrReader)->readFromBlob(base64_decode(explode(',', QrCode::png($fixedPublic))[1]))->data)->toBe($fixedPublic)
        ->and((new QrReader)->readFromBlob(base64_decode(explode(',', QrCode::png($internal))[1]))->data)->toBe($internal);
});

test('las condiciones salen del parámetro o, si no hay, del texto por defecto', function () {
    expect($this->document->snapshot['terms'])->toContain('El cliente declara');

    AppSettings::instance()->set('workshop.intake_terms', 'Condiciones propias del taller.');

    expect(app(BuildIntakeReceiptSnapshot::class)->handle($this->order)['terms'])->toBe('Condiciones propias del taller.');
});

test('el comprobante se ve inline y se baja con download=1', function () {
    $url = route('work-orders.documents.show', [$this->order, $this->document]);

    $inline = $this->actingAs($this->admin)->get($url)->assertOk();
    expect($inline->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($inline->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($inline->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($inline->headers->get('Cache-Control'))->toContain('no-store');

    $this->actingAs($this->admin)->get($url.'?download=1')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="'.$this->order->code.'-intake_receipt.pdf"');
});

test('si el archivo fue alterado o falta, no se sirve', function () {
    $url = route('work-orders.documents.show', [$this->order, $this->document]);

    Storage::disk('local')->put($this->document->path, '%PDF alterado');
    $this->actingAs($this->admin)->get($url)->assertNotFound();

    Storage::disk('local')->delete($this->document->path);
    $this->actingAs($this->admin)->get($url)->assertNotFound();
});

test('un documento de otra orden da 404 (IDOR)', function () {
    $other = app(CreateWorkOrder::class)->handle($this->admin, intakePayload(Client::factory()->create()));

    $this->actingAs($this->admin)->get(route('work-orders.documents.show', [$other, $this->document]))->assertNotFound();
});

test('regenerar crea un documento nuevo, deja el anterior y registra el evento', function () {
    $this->actingAs($this->admin)
        ->post(route('work-orders.intake-receipt.regenerate', $this->order))
        ->assertRedirect(route('work-orders.show', ['workOrder' => $this->order, 'print' => 'intake']))
        ->assertSessionHas('success');

    $latest = $this->order->latestDocument(DocumentKind::IntakeReceipt);

    expect($this->order->documents()->count())->toBe(2)
        ->and($latest->id)->not->toBe($this->document->id)
        ->and($latest->path)->not->toBe($this->document->path)
        ->and(Storage::disk('local')->exists($this->document->path))->toBeTrue()
        ->and(Activity::query()->where('log_name', ActivityLog::Workshop->value)->where('event', 'document_regenerated')->exists())->toBeTrue();
});

test('la ficha recibe los documentos y las URLs, con el link público armado y sin el token suelto', function () {
    $response = $this->actingAs($this->admin)->get(route('work-orders.show', $this->order))->assertOk();
    $props = $response->viewData('page')['props'];

    expect($props['documents'])->toHaveCount(1)
        ->and($props['documents'][0]['current'])->toBeTrue()
        ->and($props['documents'][0]['url'])->toBe(route('work-orders.documents.show', [$this->order, $this->document]))
        ->and($props['urls']['public_link'])->toBe(AppUrl::route('public-status.show', ['token' => $this->order->public_token]))
        ->and($props['urls']['label'])->toBe(route('work-orders.label', $this->order))
        ->and($props['urls']['internal'])->toEndWith('/ot/'.$this->order->number);

    $encoded = json_encode($props);
    expect($encoded)->not->toContain('S3cretaXYZ')->not->toContain('"pickup_code"')->not->toContain('public_token');
});

test('sin permiso, el comprobante y su regeneración dan 403', function () {
    $noView = orderUser([], withView: false);
    $viewOnly = orderUser();
    $show = route('work-orders.documents.show', [$this->order, $this->document]);
    $regenerate = route('work-orders.intake-receipt.regenerate', $this->order);

    $this->actingAs($noView)->get($show)->assertForbidden();
    $this->actingAs($noView)->post($regenerate)->assertForbidden();
    $this->actingAs($viewOnly)->get($show)->assertOk();
    $this->actingAs($viewOnly)->post($regenerate)->assertForbidden();
    $this->actingAs(orderUser([P::WorkOrdersUpdate]))->post($regenerate)->assertRedirect();
});

test('regenerar el link público invalida el anterior, lo registra sin el token y pide update', function () {
    $old = $this->order->public_token;
    $url = route('work-orders.public-link.regenerate', $this->order);

    $this->actingAs(orderUser())->post($url)->assertForbidden();
    $this->actingAs($this->admin)->post($url)->assertRedirect(route('work-orders.show', $this->order))->assertSessionHas('success');

    $fresh = $this->order->fresh();

    expect($fresh->public_token)->not->toBe($old)->toHaveLength(43);
    $this->get(route('public-status.show', $old))->assertNotFound();
    $this->get(route('public-status.show', $fresh->public_token))->assertOk();

    $log = Activity::query()->where('event', 'public_link_regenerated')->firstOrFail();
    expect(json_encode($log->toArray()))->not->toContain($old)->not->toContain($fresh->public_token);
});
