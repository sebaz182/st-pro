<?php

namespace App\Events;

use App\Models\Quote;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A quote was accepted or rejected (check $quote->status). Dispatched after the commit.
 */
class QuoteDecided
{
    use Dispatchable;

    public function __construct(public readonly Quote $quote) {}
}
