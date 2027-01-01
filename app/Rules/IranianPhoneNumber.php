<?php

namespace App\Rules;

use App\Support\Phone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An Iranian landline or mobile number: eleven digits starting with 0 once
 * Phone::normalize has turned Persian or Arabic digits, spaces, dashes and
 * a +98 prefix into the canonical local form.
 */
final class IranianPhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^0\d{10}$/', Phone::normalize($value)) !== 1) {
            $fail(__('validation.iranian_phone'));
        }
    }
}
