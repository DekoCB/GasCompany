<?php

declare(strict_types=1);

namespace App\Shared\Services;

use App\Shared\Enums\RoleName;
use App\Shared\Support\ModuleRegistry;
use App\Shared\Support\RoleMatrix;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Mantiene sincronizados el catálogo de permisos (config/modules.php) y los
 * roles base. Es idempotente: se puede ejecutar en cada despliegue.
 *
 * - Siempre crea los permisos que falten.
 * - Crea los roles que falten con sus permisos por defecto.
 * - Solo reaplica los permisos por defecto a roles existentes si se pide
 *   explícitamente ($resetRoles), para no pisar ajustes hechos por el cliente.
 * - El superadministrador siempre conserva el catálogo completo.
 */
final class PermissionSynchronizer
{
    /**
     * @return array{permissions_created: int, roles_created: int, roles_reset: int}
     */
    public function sync(bool $resetRoles = false): array
    {
        return DB::transaction(function () use ($resetRoles): array {
            $result = ['permissions_created' => 0, 'roles_created' => 0, 'roles_reset' => 0];

            foreach (ModuleRegistry::permissionNames() as $name) {
                $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);

                if ($permission->wasRecentlyCreated) {
                    $result['permissions_created']++;
                }
            }

            foreach (RoleName::cases() as $roleName) {
                $role = Role::firstOrCreate(['name' => $roleName->value, 'guard_name' => 'web']);
                $isNew = $role->wasRecentlyCreated;

                if ($isNew) {
                    $result['roles_created']++;
                }

                if ($isNew || $resetRoles || $roleName->isSuperadmin()) {
                    $role->syncPermissions(RoleMatrix::permissionsFor($roleName));

                    if (! $isNew && $resetRoles && ! $roleName->isSuperadmin()) {
                        $result['roles_reset']++;
                    }
                }
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $result;
        });
    }
}
