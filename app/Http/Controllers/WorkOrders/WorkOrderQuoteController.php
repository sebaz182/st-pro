<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\Quotes\CreateQuote;
use App\Actions\Quotes\DiscardQuoteDraft;
use App\Actions\Quotes\SaveQuoteDraft;
use App\Enums\QuoteDecisionChannel;
use App\Enums\QuoteLineKind;
use App\Enums\QuoteStatus;
use App\Enums\VatMode;
use App\Http\Concerns\PresentsQuotes;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quotes\SaveQuoteDraftRequest;
use App\Models\Quote;
use App\Models\WorkOrder;
use App\Support\AppSettings;
use App\Support\AppUrl;
use App\Support\BusinessClock;
use App\Support\WorkshopSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Quotes of a work order (docs/modulos/presupuestos.md 8.3 and 8.4): create the
 * draft, edit it, discard it, and see a sent one. Sending, revising and
 * answering live in WorkOrderQuoteActionController. {quote} is resolved from
 * the work order (another work order's quote is a 404).
 */
class WorkOrderQuoteController extends Controller
{
    use PresentsQuotes;

    public function store(Request $request, WorkOrder $workOrder, CreateQuote $action): RedirectResponse
    {
        $this->authorize('quote', $workOrder);

        $quote = $action->handle($request->user(), $workOrder);

        return to_route('work-orders.quotes.edit', [$workOrder, $quote])->with('success', __('quotes.flash.created'));
    }

    public function show(Request $request, WorkOrder $workOrder, Quote $quote): Response|RedirectResponse
    {
        $this->authorize('view', $quote);

        $actor = $request->user();

        if ($quote->isDraft() && $actor->can('update', $quote)) {
            return to_route('work-orders.quotes.edit', [$workOrder, $quote]);
        }

        $quote->load(['lines', 'sentBy:id,name', 'decidedBy:id,name']);
        $workOrder->load(['client:id,name,deleted_at', 'device']);

        return Inertia::render('work-orders/quotes/Show', [
            'work_order' => $this->summary($workOrder),
            'quote' => $this->presentQuote($quote, $workOrder, $actor, withLines: true),
            'channels' => QuoteDecisionChannel::staffOptions(),
            'prices_text' => $quote->vat_mode === VatMode::Included ? (string) AppSettings::instance()->get('workshop.prices_text', '') : null,
            'urls' => [
                'back' => route('work-orders.show', $workOrder),
                'accept' => route('work-orders.quotes.accept', [$workOrder, $quote]),
                'reject' => route('work-orders.quotes.reject', [$workOrder, $quote]),
                'revise' => route('work-orders.quotes.revise', [$workOrder, $quote]),
                // Only while the client can still answer: sent and not expired (the token is never a prop on its own).
                'public_link' => $quote->status === QuoteStatus::Sent && ! $quote->isEffectivelyExpired() && $workOrder->public_token ? AppUrl::route('public-status.show', ['token' => $workOrder->public_token]) : null,
                'pdf' => route('work-orders.quotes.pdf', [$workOrder, $quote]),
                'pdf_download' => route('work-orders.quotes.pdf', [$workOrder, $quote, 'download' => 1]),
            ],
        ]);
    }

    public function edit(Request $request, WorkOrder $workOrder, Quote $quote): Response|RedirectResponse
    {
        $this->authorize('update', $quote);

        if (! $quote->isDraft()) {
            return to_route('work-orders.quotes.show', [$workOrder, $quote]);
        }

        $quote->load('lines');
        $workOrder->loadMissing(['client:id,name,deleted_at', 'device']);
        $settings = AppSettings::instance();
        $today = BusinessClock::today();

        return Inertia::render('work-orders/quotes/Edit', [
            'work_order' => $this->summary($workOrder) + [
                'diagnosis' => $workOrder->diagnosis,
                'diagnosis_fee' => $workOrder->diagnosis_fee,
            ],
            'quote' => $this->presentQuote($quote, $workOrder, $request->user(), withLines: true),
            'options' => [
                'line_kinds' => QuoteLineKind::options(),
                'vat_modes' => array_map(fn (VatMode $mode) => ['value' => $mode->value, 'label' => $mode->label()], VatMode::cases()),
                'vat_rates' => ['10.50', '21.00', '27.00'],
                'max_lines' => SaveQuoteDraftRequest::MAX_LINES,
            ],
            'prices_text' => (string) $settings->get('workshop.prices_text', ''),
            'public_decision' => $settings->bool('workshop.public_quote_decision', true),
            'defaults' => [
                'today' => $today->toDateString(),
                'valid_until' => $today->addDays(max(1, (int) $settings->get('workshop.quote_validity_days', 15)))->toDateString(),
                'max_valid_until' => $today->addDays(90)->toDateString(),
                'estimated_delivery_on' => $workOrder->estimated_delivery_on?->toDateString(),
                // What the settings say today (a draft keeps the mode it was created with: the screen warns if they differ).
                'vat_mode' => WorkshopSettings::values()['vat_mode'],
                'vat_rate' => WorkshopSettings::values()['vat_rate'],
            ],
            'urls' => [
                'back' => route('work-orders.show', $workOrder),
                'update' => route('work-orders.quotes.update', [$workOrder, $quote]),
                'send' => route('work-orders.quotes.send', [$workOrder, $quote]),
                'preview' => route('work-orders.quotes.preview', [$workOrder, $quote]),
                'discard' => route('work-orders.quotes.destroy', [$workOrder, $quote]),
            ],
        ]);
    }

    public function update(SaveQuoteDraftRequest $request, WorkOrder $workOrder, Quote $quote, SaveQuoteDraft $action): RedirectResponse
    {
        $action->handle($request->user(), $workOrder, $quote, $request->validated());

        return back()->with('success', __('quotes.flash.saved'));
    }

    public function destroy(Request $request, WorkOrder $workOrder, Quote $quote, DiscardQuoteDraft $action): RedirectResponse
    {
        $this->authorize('delete', $quote);

        $action->handle($request->user(), $workOrder, $quote);

        return to_route('work-orders.show', $workOrder)->with('success', __('quotes.flash.discarded'));
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(WorkOrder $order): array
    {
        return [
            'id' => $order->id,
            'code' => $order->code,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'client' => $order->client?->name,
            'device' => $order->device?->name,
            'url' => route('work-orders.show', $order),
        ];
    }
}
