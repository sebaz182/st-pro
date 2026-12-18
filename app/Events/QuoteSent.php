<?php

namespace App\Events;

use App\Models\Quote;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A quote was issued (sent). Dispatched after the commit; Step 7 listens to it
 * to notify the client.
 */
class QuoteSent
{
    use Dispatchable;

    public function __construct(public readonly Quote $quote) {}
}
