<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Roles iniciales del sistema (Módulo 13). El nombre (value) es el identificador
 * persistido en la tabla `roles`; la etiqueta es solo para la interfaz.
 */
enum RoleName: string
{
    case Superadmin = 'superadmin';
    case GerenteGeneral = 'gerente_general';
    case Administrador = 'administrador';
    case EncargadoVentas = 'encargado_ventas';
    case Cajero = 'cajero';
    case EncargadoAlmacen = 'encargado_almacen';
    case EncargadoCobranzas = 'encargado_cobranzas';
    case EncargadoCompras = 'encargado_compras';

    public function label(): string
    {
        return match ($this) {
            self::Superadmin => 'Superadministrador',
            self::GerenteGeneral => 'Gerente general',
            self::Administrador => 'Administrador',
            self::EncargadoVentas => 'Encargado de ventas',
            self::Cajero => 'Cajero',
            self::EncargadoAlmacen => 'Encargado de almacén',
            self::EncargadoCobranzas => 'Encargado de cobranzas',
            self::EncargadoCompras => 'Encargado de compras',
        };
    }

    /** El superadministrador tiene acceso total y solo él puede gestionar a otros superadministradores. */
    public function isSuperadmin(): bool
    {
        return $this === self::Superadmin;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $r) => $r->value, self::cases());
    }
}
