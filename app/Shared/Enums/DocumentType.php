<?php

declare(strict_types=1);

namespace App\Shared\Enums;

use App\Shared\Rules\Ruc;

/**
 * Tipos de documento de identidad de clientes y proveedores.
 */
enum DocumentType: string
{
    case Dni = 'dni';
    case Ruc = 'ruc';
    case Ce = 'ce';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Dni => 'DNI',
            self::Ruc => 'RUC',
            self::Ce => 'Carné de extranjería',
            self::Other => 'Otro',
        };
    }

    /** Devuelve null si el número es válido para el tipo; si no, el mensaje de error. */
    public function validate(string $number): ?string
    {
        return match ($this) {
            self::Dni => preg_match('/^\d{8}$/', $number) ? null : 'El DNI debe tener 8 dígitos.',
            self::Ruc => Ruc::isValid($number) ? null : 'El RUC no es válido.',
            self::Ce => preg_match('/^[A-Za-z0-9]{9,12}$/', $number) ? null : 'El carné de extranjería debe tener entre 9 y 12 caracteres alfanuméricos.',
            self::Other => preg_match('/^[A-Za-z0-9\-]{3,20}$/', $number) ? null : 'El documento debe tener entre 3 y 20 caracteres (letras, números o guion).',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $t) => ['value' => $t->value, 'label' => $t->label()], self::cases());
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
