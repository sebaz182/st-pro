<?php

namespace App\Enums;

/**
 * Kind of client. Labels live in lang/<locale>/clients.php.
 */
enum ClientType: string
{
    case Individual = 'individual';
    case Business = 'business';

    public function label(): string
    {
        return __('clients.types.'.$this->value);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $type) => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
