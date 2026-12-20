<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class IndonesianPhone implements ValidationRule
{
    // 08xxxxxxxxxx (12 digit) atau +628xxxxxxxxxx (13 digit, tanpa tanda +).
    public const PATTERN = '/\A(08\d{10}|\+628\d{10})\z/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match(self::PATTERN, $value)) {
            $fail('Nomor telepon harus diawali 08 (12 digit) atau +628 (13 digit), hanya angka.');
        }
    }
}
