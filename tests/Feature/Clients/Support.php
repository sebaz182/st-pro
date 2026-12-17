<?php

/**
 * Valid payload of a client; the fields are overridden per test.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function clientPayload(array $overrides = []): array
{
    return [
        'type' => 'individual',
        'name' => 'Juan Pérez',
        'document_type' => 'dni',
        'document_number' => '30123456',
        'mobile_phone' => '11 2345-6789',
        'email' => 'juan@example.com',
        'address' => 'Calle 123',
        'city' => 'Rosario',
        'notes' => 'Prefiere WhatsApp',
        ...$overrides,
    ];
}
