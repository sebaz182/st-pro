<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\Quotes\AcceptQuote;
use App\Actions\Quotes\RejectQuote;
use App\Actions\Quotes\ReviseQuote;
use App\Actions\Quotes\SendQuote;
use App\Enums\QuoteDecisionChannel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quotes\AcceptQuoteRequest;
use App\Http\Requests\Quotes\RejectQuoteRequest;
use App\Http\Requests\Quotes\SendQuoteRequest;
use App\Models\Quote;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * State changes of a quote: send, revise, accept and reject (the last two
 * registered by the staff). Each action locks the work order and the quote and
 * answers 409 (or back with a message) if the screen is old.
 */
class WorkOrderQuoteActionController extends Controller
{
    public function send(SendQuoteRequest $request, WorkOrder $workOrder, Quote $quote, SendQuote $action): RedirectResponse
    {
        $sent = $action->handle(
            $request->user(),
            $workOrder,
            $quote,
            $request->validated('valid_until'),
            $request->validated('estimated_delivery_on'),
        );

        return to_route('work-orders.show', $workOrder)->with('success', __('quotes.flash.sent', ['code' => $sent->code]));
    }

    public function revise(Request $request, WorkOrder $workOrder, Quote $quote, ReviseQuote $action): RedirectResponse
    {
        $this->authorize('revise', $quote);

        $draft = $action->handle($request->user(), $workOrder, $quote);

        return to_route('work-orders.quotes.edit', [$workOrder, $draft])->with('success', __('quotes.flash.revised'));
    }

    public function accept(AcceptQuoteRequest $request, WorkOrder $workOrder, Quote $quote, AcceptQuote $action): RedirectResponse
    {
        $accepted = $action->handle(
            $request->user(),
            $workOrder,
            $quote,
            QuoteDecisionChannel::from($request->validated('channel')),
            acceptLate: $request->boolean('accept_late'),
        );

        return to_route('work-orders.show', $workOrder)->with('success', __($accepted->accepted_late ? 'quotes.flash.accepted_late' : 'quotes.flash.accepted', ['code' => $accepted->code]));
    }

    public function reject(RejectQuoteRequest $request, WorkOrder $workOrder, Quote $quote, RejectQuote $action): RedirectResponse
    {
        $rejected = $action->handle(
            $request->user(),
            $workOrder,
            $quote,
            QuoteDecisionChannel::from($request->validated('channel')),
            $request->validated('reason'),
        );

        return to_route('work-orders.show', $workOrder)->with('success', __('quotes.flash.rejected', ['code' => $rejected->code]));
    }
}
