<?php

declare(strict_types=1);

namespace App\Shared\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** El acceso puede ser un correo válido o un nombre de usuario simple (p. ej. "cajero"). */
final class LoginName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ok = is_string($value) && (str_contains($value, '@')
            ? filter_var($value, FILTER_VALIDATE_EMAIL) !== false
            : preg_match('/^[A-Za-z0-9._\-]{3,30}$/', $value) === 1);

        if (! $ok) {
            $fail('El :attribute debe ser un correo válido o un usuario de 3 a 30 letras o números, sin espacios.');
        }
    }
}
