<?php

namespace App\Enums;

/**
 * Kind of lock of the device. A pattern is stored as the sequence of dots of
 * the 3x3 grid ("1-5-9-6").
 */
enum DevicePasswordType: string
{
    case Pin = 'pin';
    case Password = 'password';
    case Pattern = 'pattern';

    public function label(): string
    {
        return __('work_orders.password_types.'.$this->value);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $type) => ['value' => $type->value, 'label' => $type->label()], self::cases());
    }
}
