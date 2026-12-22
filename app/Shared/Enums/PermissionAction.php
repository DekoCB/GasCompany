<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Acciones de permiso (Módulo 13). Un permiso se nombra "modulo.accion".
 */
enum PermissionAction: string
{
    case View = 'view';
    case Create = 'create';
    case Edit = 'edit';
    case Annul = 'annul';
    case Approve = 'approve';
    case Export = 'export';
    case Configure = 'configure';
    case Charge = 'charge';

    public function label(): string
    {
        return match ($this) {
            self::View => 'Ver',
            self::Create => 'Crear',
            self::Edit => 'Editar',
            self::Annul => 'Anular',
            self::Approve => 'Aprobar',
            self::Export => 'Exportar',
            self::Configure => 'Configurar',
            self::Charge => 'Cobrar',
        };
    }
}
