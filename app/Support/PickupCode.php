<?php

namespace App\Support;

/**
 * Pickup code printed on the client's copy: 6 characters without the ones
 * that look alike (0/O, 1/I).
 */
final class PickupCode
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function generate(): string
    {
        $code = '';

        for ($i = 0; $i < 6; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }
}
