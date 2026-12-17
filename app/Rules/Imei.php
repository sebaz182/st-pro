<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * IMEI: 15 digits whose last digit is the Luhn check digit.
 */
class Imei implements ValidationRule
{
    public static function isValid(string $value): bool
    {
        if (! preg_match('/^\d{15}$/', $value)) {
            return false;
        }

        $sum = 0;

        foreach (array_reverse(str_split($value)) as $i => $digit) {
            $n = (int) $digit;

            if ($i % 2 === 1) {
                $n *= 2;
                $n = $n > 9 ? $n - 9 : $n;
            }

            $sum += $n;
        }

        return $sum % 10 === 0;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail(__('devices.validation.imei_invalid'));
        }
    }
}
