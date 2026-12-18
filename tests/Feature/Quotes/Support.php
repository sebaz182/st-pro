<?php

use App\Actions\Quotes\CreateQuote;
use App\Actions\Quotes\SaveQuoteDraft;
use App\Actions\Quotes\SendQuote;
use App\Enums\PermissionName as P;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;

/**
 * Lines of the example of docs/modulos/presupuestos.md 4.1 (itemized 21 %: total 15.087,64).
 *
 * @return list<array<string, string>>
 */
function quoteLines(): array
{
    return [
        ['kind' => 'labor', 'description' => 'Mano de obra', 'quantity' => '1', 'unit_price' => '10000.00'],
        ['kind' => 'part', 'description' => 'Conector de carga', 'quantity' => '2', 'unit_price' => '1234.56'],
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function quotePayload(array $overrides = []): array
{
    return [
        'lines' => quoteLines(),
        'vat_mode' => 'included',
        'vat_rate' => null,
        'notes_for_client' => null,
        ...$overrides,
    ];
}

/**
 * Work order in diagnosis with the diagnosis loaded and a future estimated date.
 *
 * @param  array<string, mixed>  $attributes
 */
function diagnosedOrder(array $attributes = []): WorkOrder
{
    return WorkOrder::factory()->inDiagnosis()->create([
        'diagnosis' => 'Conector de carga dañado.',
        'estimated_delivery_on' => now()->addDays(5)->toDateString(),
        ...$attributes,
    ]);
}

/**
 * The real flow: create, fill and send a quote, as the actions do.
 *
 * @param  array<string, mixed>  $payload
 */
function sendQuoteFor(WorkOrder $order, ?User $actor = null, array $payload = []): Quote
{
    $actor ??= User::factory()->admin()->create();
    $draft = app(CreateQuote::class)->handle($actor, $order);
    app(SaveQuoteDraft::class)->handle($actor, $order, $draft, quotePayload($payload));

    return app(SendQuote::class)->handle($actor, $order, $draft->refresh());
}

/**
 * Routes of the quotes: [method, URL builder (order, quote), payload, permissions that grant it].
 *
 * @return array<string, array{0: string, 1: Closure, 2: Closure, 3: list<P>}>
 */
function quoteRoutes(): array
{
    $none = fn () => [];

    return [
        'store' => ['POST', fn ($o) => route('work-orders.quotes.store', $o), $none, [P::WorkOrdersQuote]],
        'show' => ['GET', fn ($o, $q) => route('work-orders.quotes.show', [$o, $q]), $none, [P::WorkOrdersView]],
        'edit' => ['GET', fn ($o, $q) => route('work-orders.quotes.edit', [$o, $q]), $none, [P::WorkOrdersQuote]],
        'update' => ['PUT', fn ($o, $q) => route('work-orders.quotes.update', [$o, $q]), fn () => quotePayload(), [P::WorkOrdersQuote]],
        'destroy' => ['DELETE', fn ($o, $q) => route('work-orders.quotes.destroy', [$o, $q]), $none, [P::WorkOrdersQuote]],
        'preview' => ['GET', fn ($o, $q) => route('work-orders.quotes.preview', [$o, $q]), $none, [P::WorkOrdersQuote]],
        'pdf' => ['GET', fn ($o, $q) => route('work-orders.quotes.pdf', [$o, $q]), $none, [P::WorkOrdersView]],
        'send' => ['POST', fn ($o, $q) => route('work-orders.quotes.send', [$o, $q]), $none, [P::WorkOrdersQuote]],
        'revise' => ['POST', fn ($o, $q) => route('work-orders.quotes.revise', [$o, $q]), $none, [P::WorkOrdersQuote]],
        'accept' => ['POST', fn ($o, $q) => route('work-orders.quotes.accept', [$o, $q]), fn () => ['channel' => 'counter'], [P::WorkOrdersDecide]],
        'reject' => ['POST', fn ($o, $q) => route('work-orders.quotes.reject', [$o, $q]), fn () => ['channel' => 'counter'], [P::WorkOrdersDecide]],
    ];
}
