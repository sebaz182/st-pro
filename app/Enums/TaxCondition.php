<?php

namespace App\Enums;

/**
 * VAT condition of the business. Labels live in lang/<locale>/business.php.
 */
enum TaxCondition: string
{
    case Registered = 'registered';
    case Monotax = 'monotax';
    case Exempt = 'exempt';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return __('business.tax_conditions.'.$this->value);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $condition) => ['value' => $condition->value, 'label' => $condition->label()],
            self::cases(),
        );
    }
}
