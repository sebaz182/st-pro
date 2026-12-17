<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Name used to search clients: lowercase, without accents or punctuation and
 * with collapsed spaces. "Pérez, Juan  " and "perez juan" are the same.
 */
final class ClientNameNormalizer
{
    public static function normalize(?string $name): string
    {
        $text = Str::lower(Str::ascii((string) $name));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }
}
