<?php

namespace App\Policies;

use App\Models\Quote;
use App\Models\User;

/**
 * Quotes (docs/modulos/presupuestos.md 7). Permissions only, always through the
 * work order they belong to: seeing needs work_orders.view, working on a quote
 * needs work_orders.quote and answering it needs work_orders.decide (both also
 * require view, see WorkOrderPolicy). The state of the quote is checked by the actions.
 */
class QuotePolicy
{
    public function view(User $actor, Quote $quote): bool
    {
        return $actor->can('view', $quote->workOrder);
    }

    public function update(User $actor, Quote $quote): bool
    {
        return $actor->can('quote', $quote->workOrder);
    }

    public function delete(User $actor, Quote $quote): bool
    {
        return $this->update($actor, $quote);
    }

    public function send(User $actor, Quote $quote): bool
    {
        return $this->update($actor, $quote);
    }

    public function revise(User $actor, Quote $quote): bool
    {
        return $this->update($actor, $quote);
    }

    public function decide(User $actor, Quote $quote): bool
    {
        return $actor->can('decide', $quote->workOrder);
    }
}
