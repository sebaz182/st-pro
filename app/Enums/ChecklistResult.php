<?php

namespace App\Enums;

/**
 * Result of one item of the intake checklist. "No mark" is stored as null.
 */
enum ChecklistResult: string
{
    case Works = 'works';
    case Fails = 'fails';
    case Untested = 'untested';

    public function label(): string
    {
        return __('work_orders.checklist_results.'.$this->value);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
