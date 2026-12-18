<?php

namespace App\Enums;

/**
 * Included: prices are final. Itemized: prices are net and the IVA is added once over the subtotal.
 */
enum VatMode: string
{
    case Included = 'included';
    case Itemized = 'itemized';

    public function label(): string
    {
        return __('quotes.vat_modes.'.$this->value);
    }
}
