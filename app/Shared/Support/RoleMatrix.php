<?php

declare(strict_types=1);

namespace App\Shared\Support;

use App\Shared\Enums\RoleName;

/**
 * Permisos POR DEFECTO de cada rol. Es una propuesta inicial pendiente de
 * validación con la empresa (ver docs/15-pendientes-y-decisiones.md, D-03).
 * Una vez creado el rol, los administradores pueden ajustarlo desde la
 * pantalla de Roles; estos valores solo se aplican al crear el rol o al
 * ejecutar `php artisan erp:permissions --reset-roles`.
 */
final class RoleMatrix
{
    /**
     * @return list<string> Permisos "modulo.accion" del rol.
     */
    public static function permissionsFor(RoleName $role): array
    {
        $all = ModuleRegistry::permissionNames();

        // Superadmin: todo (además de Gate::before en AppServiceProvider).
        if ($role === RoleName::Superadmin) {
            return $all;
        }

        $grants = match ($role) {
            // Visión total de solo lectura + aprobar + exportar; no administra.
            RoleName::GerenteGeneral => self::everything(['view', 'approve', 'export'], except: ['users', 'roles', 'settings']),

            // Todo; puede VER los roles pero solo el superadmin los configura.
            RoleName::Administrador => [
                ...self::everything(
                    ['view', 'create', 'edit', 'annul', 'approve', 'export', 'configure', 'charge'],
                    except: ['roles'],
                ),
                'roles' => ['view'],
            ],

            RoleName::EncargadoVentas => [
                'dashboard' => ['view'],
                'customers' => ['view', 'create', 'edit'],
                'products' => ['view'],
                'inventory' => ['view'],
                'sales' => ['view', 'create', 'edit', 'export'],
                'orders' => ['view', 'create', 'annul'],
                'plant' => ['view', 'export'],
                'statistics' => ['view'],
                'containers' => ['view', 'create', 'export'],
                'credits' => ['view'],
                'account_statements' => ['view', 'export'],
                'reports' => ['view'],
            ],

            RoleName::Cajero => [
                'customers' => ['view'],
                'sales' => ['view'],
                'orders' => ['view', 'charge', 'annul'],
                'plant' => ['view'],
                'collections' => ['view', 'create'],
                'cash_register' => ['view', 'create', 'edit'],
                'containers' => ['view', 'create'],
            ],

            RoleName::EncargadoAlmacen => [
                'products' => ['view'],
                'sales' => ['view', 'create'],
                'plant' => ['view', 'create', 'annul', 'export'],
                'orders' => ['view', 'create', 'annul'],
                'purchases' => ['view'],
                'inventory' => ['view', 'create', 'edit', 'export'],
                'containers' => ['view', 'create', 'export'],
            ],

            RoleName::EncargadoCobranzas => [
                'dashboard' => ['view'],
                'customers' => ['view'],
                'credits' => ['view'],
                'collections' => ['view', 'create', 'edit', 'export'],
                'account_statements' => ['view', 'export'],
                'notifications' => ['view', 'create'],
            ],

            RoleName::EncargadoCompras => [
                'products' => ['view'],
                'suppliers' => ['view', 'create', 'edit', 'export'],
                'purchases' => ['view', 'create', 'edit', 'export'],
                'payables' => ['view', 'export'],
                'inventory' => ['view'],
            ],
        };

        // Todo rol puede entrar al panel (es la página de destino tras el login).
        // Los indicadores sensibles se protegerán uno a uno en la Fase 5.
        $grants['dashboard'] = ['view'];

        $names = [];
        foreach ($grants as $module => $actions) {
            foreach ($actions as $action) {
                $names[] = $module.'.'.$action;
            }
        }

        // Solo permisos que existen en el catálogo (protege contra erratas).
        return array_values(array_intersect($names, $all));
    }

    /**
     * @param  list<string>  $actions
     * @param  list<string>  $except  Módulos excluidos.
     * @return array<string, list<string>>
     */
    private static function everything(array $actions, array $except = []): array
    {
        $grants = [];

        foreach (ModuleRegistry::all() as $key => $module) {
            if (in_array($key, $except, true)) {
                continue;
            }

            $applicable = array_values(array_intersect($actions, $module['actions']));

            if ($applicable !== []) {
                $grants[$key] = $applicable;
            }
        }

        return $grants;
    }
}
