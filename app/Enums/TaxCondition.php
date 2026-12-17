<?php

namespace App\Enums;

/**
 * VAT condition. The business never is a final consumer (forBusiness()), the
 * clients default to it. Labels live in lang/<locale>/business.php.
 */
enum TaxCondition: string
{
    case Registered = 'registered';
    case Monotax = 'monotax';
    case Exempt = 'exempt';
    case NotApplicable = 'not_applicable';
    case FinalConsumer = 'final_consumer';

    public function label(): string
    {
        return __('business.tax_conditions.'.$this->value);
    }

    /**
     * Conditions the business itself can have (every one but final consumer).
     *
     * @return list<self>
     */
    public static function forBusiness(): array
    {
        return array_values(array_filter(self::cases(), fn (self $condition) => $condition !== self::FinalConsumer));
    }

    /**
     * @return list<string>
     */
    public static function businessValues(): array
    {
        return array_map(fn (self $condition) => $condition->value, self::forBusiness());
    }

    /**
     * Options for the business screen (without final consumer).
     *
     * @return list<array{value: string, label: string}>
     */
    public static function businessOptions(): array
    {
        return self::options(self::forBusiness());
    }

    /**
     * @param  list<self>|null  $conditions  every case when null
     * @return list<array{value: string, label: string}>
     */
    public static function options(?array $conditions = null): array
    {
        return array_map(
            fn (self $condition) => ['value' => $condition->value, 'label' => $condition->label()],
            $conditions ?? self::cases(),
        );
    }
}
