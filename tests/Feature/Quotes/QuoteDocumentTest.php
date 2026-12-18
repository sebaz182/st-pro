<?php

use App\Actions\Documents\StoreDocument;
use App\Actions\Quotes\BuildQuoteSnapshot;
use App\Actions\Quotes\CreateQuote;
use App\Actions\Quotes\GenerateQuoteDocument;
use App\Actions\Quotes\SaveQuoteDraft;
use App\Actions\Quotes\SendQuote;
use App\Enums\DocumentKind;
use App\Enums\QuoteStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Document;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

function secretOrder(): WorkOrder
{
    $order = diagnosedOrder(['device_password' => 'S3cretaXYZ', 'device_password_type' => 'password', 'pickup_code' => 'K7M4P2']);
    $order->notes()->create(['body' => 'Nota interna reservada']);

    return $order;
}

test('enviar guarda el PDF una sola vez, inmutable, con su SHA-256 y el snapshot', function () {
    $order = secretOrder();
    $quote = sendQuoteFor($order, $this->admin);

    $documents = Document::query()->where('documentable_type', $quote->getMorphClass())->where('documentable_id', $quote->id)->get();
    expect($documents)->toHaveCount(1);

    $document = $documents->first();
    $bytes = Storage::disk('local')->get($document->path);

    expect($document->type)->toBe(DocumentKind::Quote)
        ->and($bytes)->toStartWith('%PDF')
        ->and($document->sha256)->toBe(hash('sha256', $bytes))
        ->and($document->size)->toBe(strlen($bytes))
        ->and($document->snapshot)->toEqual($quote->fresh()->snapshot)
        ->and($quote->latestDocument()->id)->toBe($document->id);

    // Looking at it again never generates another one.
    $this->actingAs($this->admin)->get(route('work-orders.quotes.pdf', [$order, $quote]))->assertOk();
    expect(Document::query()->where('type', DocumentKind::Quote->value)->count())->toBe(1);

    expect(fn () => $document->forceFill(['sha256' => 'x'])->save())->toThrow(LogicException::class);
});

test('el snapshot y la plantilla no llevan contraseña, código de retiro, token ni notas internas', function () {
    $order = secretOrder();
    $quote = sendQuoteFor($order, $this->admin)->refresh();
    $json = json_encode($quote->snapshot);
    $html = view('documents.quote', app(GenerateQuoteDocument::class)->viewData($quote, $quote->snapshot))->render();

    foreach ([$json, $html] as $text) {
        expect($text)->not->toContain('S3cretaXYZ')
            ->not->toContain('K7M4P2')
            ->not->toContain($order->public_token)
            ->not->toContain('Nota interna reservada');
    }

    // And it does carry what the client must see.
    expect($html)->toContain($quote->code)->toContain('Conector de carga')->toContain('Conector de carga dañado.')
        ->toContain('Acepto el presupuesto')->toContain('Escaneá para ver este presupuesto y responderlo')
        ->toContain('src="data:image/png;base64')->not->toContain('BORRADOR');
});

test('la plantilla muestra IVA discriminado, el descuento del diagnóstico y el saldo', function () {
    $order = diagnosedOrder(['diagnosis_fee' => 5000]);
    $actor = $this->admin;
    $draft = app(CreateQuote::class)->handle($actor, $order);
    app(SaveQuoteDraft::class)->handle($actor, $order, $draft, quotePayload(['vat_mode' => 'itemized', 'vat_rate' => '21.00']));
    $quote = app(SendQuote::class)->handle($actor, $order, $draft->refresh())->refresh();
    $html = view('documents.quote', app(GenerateQuoteDocument::class)->viewData($quote, $quote->snapshot))->render();

    expect($html)->toContain('IVA 21 %')->toContain('2.618,52')->toContain('15.087,64')
        ->toContain('Menos ingreso de diagnóstico')->toContain('10.087,64');
});

test('en precios finales la plantilla muestra el texto de precios', function () {
    $quote = sendQuoteFor(diagnosedOrder(), $this->admin)->refresh();
    $html = view('documents.quote', app(GenerateQuoteDocument::class)->viewData($quote, $quote->snapshot))->render();

    expect($html)->toContain('Precios con IVA incluido')->not->toContain('IVA 21');
});

test('si falla el PDF se revierte todo: sin número, sin snapshot, sin documento y la OT sigue igual', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);
    app(SaveQuoteDraft::class)->handle($this->admin, $order, $draft, quotePayload());

    app()->bind(GenerateQuoteDocument::class, fn () => new class(app(StoreDocument::class)) extends GenerateQuoteDocument
    {
        public function handle(User $actor, Quote $quote, array $snapshot): Document
        {
            throw new RuntimeException('falló el PDF');
        }
    });

    expect(fn () => app(SendQuote::class)->handle($this->admin, $order, $draft->refresh()))->toThrow(RuntimeException::class);

    $draft->refresh();
    expect($draft->status)->toBe(QuoteStatus::Draft)->and($draft->number)->toBeNull()->and($draft->snapshot)->toBeNull()
        ->and($order->fresh()->status)->toBe(WorkOrderStatus::InDiagnosis)
        ->and(Document::query()->where('type', DocumentKind::Quote->value)->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('documents/quotes'))->toBe([]);

    // The number was not burnt: the next quote gets the first one.
    app()->forgetInstance(GenerateQuoteDocument::class);
    app()->bind(GenerateQuoteDocument::class, fn () => new GenerateQuoteDocument(app(StoreDocument::class)));
    expect(app(SendQuote::class)->handle($this->admin, $order, $draft->refresh())->number)->toBe(1);
});

test('si no se puede guardar la fila del documento, el archivo se borra', function () {
    // documentable_id null: the insert fails after the file was written.
    $parent = new Quote;

    expect(fn () => app(StoreDocument::class)->handle($parent, DocumentKind::Quote, 'quotes/0', '%PDF-x', [], $this->admin))->toThrow(QueryException::class);
    expect(Storage::disk('local')->allFiles('documents/quotes'))->toBe([])->and(Document::query()->count())->toBe(0);
});

test('la vista previa del borrador sale con BORRADOR, sin número ni QR y no guarda nada', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);
    app(SaveQuoteDraft::class)->handle($this->admin, $order, $draft, quotePayload());

    $response = $this->actingAs($this->admin)->get(route('work-orders.quotes.preview', [$order, $draft]))->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->getContent())->toStartWith('%PDF')
        ->and(Document::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('documents/quotes'))->toBe([]);

    $snapshot = app(BuildQuoteSnapshot::class)->handle($draft->refresh(), draft: true);
    $html = view('documents.quote', app(GenerateQuoteDocument::class)->viewData($draft, $snapshot, preview: true))->render();

    expect($html)->toContain('BORRADOR')->toContain('Presupuesto en preparación')->toContain('Borrador, sin validez')
        ->not->toContain('class="qr"')->not->toContain('Escaneá');
    expect($draft->fresh()->number)->toBeNull();
});

test('la vista previa de un presupuesto ya enviado redirige al PDF guardado', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);

    $this->actingAs($this->admin)->get(route('work-orders.quotes.preview', [$order, $quote]))
        ->assertRedirect(route('work-orders.quotes.pdf', [$order, $quote]));
});

test('el PDF se sirve inline o como descarga, con las cabeceras de un archivo privado', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);

    $inline = $this->actingAs($this->admin)->get(route('work-orders.quotes.pdf', [$order, $quote]))->assertOk();
    expect($inline->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($inline->headers->get('Content-Disposition'))->toStartWith('inline;')->toContain($quote->code)
        ->and($inline->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($inline->headers->get('Cache-Control'))->toContain('no-store');

    $this->get(route('work-orders.quotes.pdf', [$order, $quote, 'download' => 1]))->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="'.$quote->code.'.pdf"');
});

test('un PDF alterado o ausente no se sirve', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);
    $document = $quote->latestDocument();

    Storage::disk('local')->put($document->path, '%PDF-alterado');
    $this->actingAs($this->admin)->get(route('work-orders.quotes.pdf', [$order, $quote]))->assertNotFound();

    Storage::disk('local')->delete($document->path);
    $this->get(route('work-orders.quotes.pdf', [$order, $quote]))->assertNotFound();
});

test('un borrador no tiene PDF guardado', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);

    $this->actingAs($this->admin)->get(route('work-orders.quotes.pdf', [$order, $draft]))->assertNotFound();
});

test('PDF y vista previa tienen throttle', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);
    RateLimiter::clear('wod|'.$this->admin->id);

    $this->actingAs($this->admin);
    foreach (range(1, 30) as $i) {
        $this->get(route('work-orders.quotes.pdf', [$order, $quote]))->assertOk();
    }

    $this->get(route('work-orders.quotes.pdf', [$order, $quote]))->assertStatus(429);
});

test('las props de la ficha, el editor y la vista traen las URLs de vista previa y PDF', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);

    $this->actingAs($this->admin)->get(route('work-orders.quotes.edit', [$order, $draft]))
        ->assertInertia(fn ($page) => $page->where('urls.preview', route('work-orders.quotes.preview', [$order, $draft]))
            ->where('quote.urls.preview', route('work-orders.quotes.preview', [$order, $draft]))
            ->where('quote.urls.pdf', null)->where('public_decision', true));

    app(SaveQuoteDraft::class)->handle($this->admin, $order, $draft, quotePayload());
    $sent = app(SendQuote::class)->handle($this->admin, $order, $draft->refresh());

    $this->get(route('work-orders.quotes.show', [$order, $sent]))
        ->assertInertia(fn ($page) => $page->where('urls.pdf', route('work-orders.quotes.pdf', [$order, $sent]))
            ->where('urls.pdf_download', route('work-orders.quotes.pdf', [$order, $sent, 'download' => 1]))
            ->where('quote.urls.preview', null));

    $this->get(route('work-orders.show', $order))
        ->assertInertia(fn ($page) => $page->where('quotes.0.urls.pdf', route('work-orders.quotes.pdf', [$order, $sent])));
});
