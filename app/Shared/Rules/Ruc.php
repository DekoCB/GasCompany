<?php

declare(strict_types=1);

namespace App\Shared\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida un RUC peruano: 11 dígitos, prefijo de tipo de contribuyente válido
 * (10, 15, 16, 17 o 20) y dígito verificador (módulo 11).
 */
final class Ruc implements ValidationRule
{
    private const WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    private const VALID_PREFIXES = ['10', '15', '16', '17', '20'];

    public static function isValid(string $value): bool
    {
        if (! preg_match('/^\d{11}$/', $value)) {
            return false;
        }

        if (! in_array(substr($value, 0, 2), self::VALID_PREFIXES, true)) {
            return false;
        }

        $sum = 0;
        foreach (self::WEIGHTS as $i => $weight) {
            $sum += ((int) $value[$i]) * $weight;
        }

        // Dígito verificador = 11 - (suma mod 11); 10 se convierte en 0 y 11 en 1.
        $expected = match (11 - ($sum % 11)) {
            10 => 0,
            11 => 1,
            default => 11 - ($sum % 11),
        };

        return (int) $value[10] === $expected;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('El :attribute no es un RUC válido.');
        }
    }
}
