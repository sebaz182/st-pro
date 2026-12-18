<?php

namespace App\Enums;

/**
 * Kind of generated document. Not "DocumentType": that one is the DNI / CUIT
 * of a client. Steps 5 and 6 add their own cases.
 */
enum DocumentKind: string
{
    case IntakeReceipt = 'intake_receipt';
    case Quote = 'quote';

    public function label(): string
    {
        return __('work_orders.documents.'.$this->value);
    }
}
