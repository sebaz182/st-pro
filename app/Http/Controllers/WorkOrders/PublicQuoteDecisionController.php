<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\Quotes\AcceptQuote;
use App\Actions\Quotes\RejectQuote;
use App\Enums\QuoteDecisionChannel;
use App\Enums\QuoteStatus;
use App\Exceptions\StaleWorkOrderException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quotes\PublicQuoteDecisionRequest;
use App\Models\Quote;
use App\Models\WorkOrder;
use App\Support\AppSettings;
use App\Support\BusinessClock;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The client answers a quote from the public link (docs/modulos/presupuestos.md
 * 6.2). Only POST (never GET), CSRF and throttle come from the route. This
 * controller resolves the token, the number and the revision the client saw;
 * the decision itself lives in AcceptQuote / RejectQuote (channel public_link,
 * with the IP). Always POST, redirect, GET with a flash message.
 */
class PublicQuoteDecisionController extends Controller
{
    public function accept(PublicQuoteDecisionRequest $request, string $token, int $number, AcceptQuote $action): Response|RedirectResponse
    {
        return $this->decide($request, $token, $number, true, fn (WorkOrder $order, Quote $quote) => $action->handle(
            null, $order, $quote, QuoteDecisionChannel::PublicLink, $request->ip(),
        ));
    }

    public function reject(PublicQuoteDecisionRequest $request, string $token, int $number, RejectQuote $action): Response|RedirectResponse
    {
        return $this->decide($request, $token, $number, false, fn (WorkOrder $order, Quote $quote) => $action->handle(
            null, $order, $quote, QuoteDecisionChannel::PublicLink, $request->validated('reason'), $request->ip(),
        ));
    }

    /**
     * @param  callable(WorkOrder, Quote): mixed  $apply
     */
    private function decide(PublicQuoteDecisionRequest $request, string $token, int $number, bool $accept, callable $apply): Response|RedirectResponse
    {
        $order = PublicStatusController::resolve($token);

        if ($order === null || ! AppSettings::instance()->bool('workshop.public_quote_decision', true)) {
            return PublicStatusController::respond('public.not-found', [], 404);
        }

        // Only among the quotes of this work order; drafts are not visible to the client.
        $quotes = Quote::query()->where('work_order_id', $order->id)->where('number', $number)
            ->where('status', '!=', QuoteStatus::Draft->value)->orderByDesc('revision')->get();

        if ($quotes->isEmpty()) {
            return PublicStatusController::respond('public.not-found', [], 404);
        }

        $revision = (int) $request->validated('revision');
        $back = to_route('public-status.show', ['token' => $token]);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $outcome = $this->evaluate($order->fresh(), $number, $revision, $accept);

            if (! $outcome instanceof Quote) {
                return $outcome === 'ok' ? $back->with('success', __($accept ? 'quotes.public.accepted_ok' : 'quotes.public.rejected_ok')) : $back->with('error', $outcome);
            }

            try {
                $apply($order, $outcome);

                return $back->with('success', __($accept ? 'quotes.public.accepted_ok' : 'quotes.public.rejected_ok'));
            } catch (StaleWorkOrderException) {
                // Someone answered in between (the counter, another tab): look again.
            }
        }

        return $back->with('error', __('quotes.public.changed'));
    }

    /**
     * What to do with the answer, given the state right now: the quote to
     * decide, "ok" (already answered in the same sense: idempotent) or the
     * message to show.
     */
    private function evaluate(WorkOrder $order, int $number, int $revision, bool $accept): Quote|string
    {
        $pending = Quote::query()->where('work_order_id', $order->id)->where('number', $number)
            ->whereIn('status', QuoteStatus::valuesOf(QuoteStatus::pending()))->first();

        if ($pending !== null) {
            if ($pending->revision !== $revision || $order->status->value !== 'awaiting_approval') {
                return __('quotes.public.changed');
            }

            return $pending->isEffectivelyExpired() ? __('quotes.public.expired_now') : $pending;
        }

        $seen = Quote::query()->where('work_order_id', $order->id)->where('number', $number)
            ->where('revision', $revision)->where('status', '!=', QuoteStatus::Draft->value)->first();

        if ($seen === null || ! in_array($seen->status, [QuoteStatus::Accepted, QuoteStatus::Rejected], true)) {
            return __('quotes.public.changed');
        }

        if (($seen->status === QuoteStatus::Accepted) === $accept) {
            return 'ok';
        }

        return __('quotes.public.already_answered', ['date' => $seen->decided_at?->timezone(BusinessClock::timezone())->format('d/m/Y')]);
    }
}
