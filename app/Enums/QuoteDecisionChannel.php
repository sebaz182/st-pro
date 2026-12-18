<?php

namespace App\Enums;

/**
 * How the client's answer reached the workshop.
 */
enum QuoteDecisionChannel: string
{
    case Counter = 'counter';
    case Phone = 'phone';
    case Whatsapp = 'whatsapp';
    case Email = 'email';
    case PublicLink = 'public_link';

    public function label(): string
    {
        return __('quotes.channels.'.$this->value);
    }

    /**
     * Channels the staff can register (never the public link).
     *
     * @return list<string>
     */
    public static function staffValues(): array
    {
        return [self::Counter->value, self::Phone->value, self::Whatsapp->value, self::Email->value];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function staffOptions(): array
    {
        return array_map(fn (string $value) => ['value' => $value, 'label' => self::from($value)->label()], self::staffValues());
    }
}
