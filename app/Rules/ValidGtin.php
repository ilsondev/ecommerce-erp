<?php

namespace App\Rules;

use App\Services\Gtin;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class ValidGtin implements ValidationRule
{
    /** @param Closure(string, ?string=): PotentiallyTranslatedString $fail */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! (new Gtin)->isValid($value)) {
            $fail('Informe um EAN/GTIN com 8, 12, 13 ou 14 dígitos e dígito verificador correto.');
        }
    }
}
