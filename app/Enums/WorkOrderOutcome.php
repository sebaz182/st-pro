<?php

namespace App\Enums;

/**
 * How a work order ended up when it reached ready_for_pickup.
 */
enum WorkOrderOutcome: string
{
    case Repaired = 'repaired';
    case NotRepairable = 'not_repairable';
    case NoFaultFound = 'no_fault_found';
    case QuoteRejected = 'quote_rejected';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return __('work_orders.outcomes.'.$this->value);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $outcome) => ['value' => $outcome->value, 'label' => $outcome->label()], self::cases());
    }
}
