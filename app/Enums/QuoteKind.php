<?php

namespace App\Enums;

/**
 * Initial quote (from the diagnosis) or extension (more work found during the repair).
 */
enum QuoteKind: string
{
    case Initial = 'initial';
    case Extension = 'extension';

    public function label(): string
    {
        return __('quotes.kinds.'.$this->value);
    }
}
