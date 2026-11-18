<?php

namespace App\Services;

use InvalidArgumentException;

class Gtin
{
    public function checkDigit(string $body): string
    {
        if (! preg_match('/^(?:[0-9]{7}|[0-9]{11}|[0-9]{12}|[0-9]{13})$/D', $body)) {
            throw new InvalidArgumentException('A base do GTIN deve conter 7, 11, 12 ou 13 dígitos.');
        }

        $sum = 0;
        $weight = 3;

        for ($index = strlen($body) - 1; $index >= 0; $index--) {
            $sum += ((int) $body[$index]) * $weight;
            $weight = $weight === 3 ? 1 : 3;
        }

        return (string) ((10 - ($sum % 10)) % 10);
    }

    public function isValid(string $value): bool
    {
        if (! preg_match('/^(?:[0-9]{8}|[0-9]{12}|[0-9]{13}|[0-9]{14})$/D', $value) || trim($value, '0') === '') {
            return false;
        }

        return $this->checkDigit(substr($value, 0, -1)) === substr($value, -1);
    }

    public function isInternal(string $value): bool
    {
        if (! $this->isValid($value)) {
            return false;
        }

        if (strlen($value) === 8) {
            return in_array($value[0], ['0', '2'], true);
        }

        if (strlen($value) === 14) {
            if ($value[0] !== '0') {
                return false;
            }

            $value = substr($value, 1);
        }

        $ean13 = str_pad($value, 13, '0', STR_PAD_LEFT);

        return str_starts_with($ean13, '02') || str_starts_with($ean13, '04') || str_starts_with($ean13, '2');
    }
}
