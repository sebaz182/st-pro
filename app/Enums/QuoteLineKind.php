<?php

namespace App\Enums;

enum QuoteLineKind: string
{
    case Labor = 'labor';
    case Part = 'part';
    case Other = 'other';

    public function label(): string
    {
        return __('quotes.line_kinds.'.$this->value);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind) => ['value' => $kind->value, 'label' => $kind->label()], self::cases());
    }
}
