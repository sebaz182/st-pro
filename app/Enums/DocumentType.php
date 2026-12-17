<?php

namespace App\Enums;

/**
 * Identity document of a client. Labels live in lang/<locale>/clients.php.
 */
enum DocumentType: string
{
    case Dni = 'dni';
    case Cuit = 'cuit';
    case Cuil = 'cuil';
    case Passport = 'passport';
    case Other = 'other';

    public function label(): string
    {
        return __('clients.document_types.'.$this->value);
    }

    /**
     * DNI, CUIT and CUIL are numeric; passport and other may carry letters.
     */
    public function isNumeric(): bool
    {
        return in_array($this, [self::Dni, self::Cuit, self::Cuil], true);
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
