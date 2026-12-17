<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Argentine CUIT/CUIL: 11 digits, known prefix and modulo 11 check digit.
 */
class Cuit implements ValidationRule
{
    private const PREFIXES = ['20', '23', '24', '25', '26', '27', '30', '33', '34'];

    private const WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    public static function isValid(string $value): bool
    {
        if (! preg_match('/^\d{11}$/', $value) || ! in_array(substr($value, 0, 2), self::PREFIXES, true)) {
            return false;
        }

        $sum = 0;
        foreach (self::WEIGHTS as $i => $weight) {
            $sum += ((int) $value[$i]) * $weight;
        }

        $check = 11 - ($sum % 11);

        if ($check === 10) {
            return false; // no valid check digit exists for this base
        }

        return ($check === 11 ? 0 : $check) === (int) $value[10];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('validation.cuit')->translate();
        }
    }
}
