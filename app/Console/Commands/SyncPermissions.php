<?php

namespace App\Console\Commands;

use App\Shared\Services\PermissionSynchronizer;
use Illuminate\Console\Command;

class SyncPermissions extends Command
{
    protected $signature = 'erp:permissions {--reset-roles : Reaplica los permisos por defecto a los roles existentes (sobrescribe ajustes manuales)}';

    protected $description = 'Sincroniza el catálogo de permisos y los roles base con config/modules.php';

    public function handle(PermissionSynchronizer $synchronizer): int
    {
        $reset = (bool) $this->option('reset-roles');

        if ($reset && ! $this->confirm('Esto sobrescribirá los permisos personalizados de TODOS los roles base. ¿Continuar?')) {
            $this->warn('Operación cancelada.');

            return self::FAILURE;
        }

        $result = $synchronizer->sync($reset);

        $this->info("Permisos creados: {$result['permissions_created']}");
        $this->info("Roles creados: {$result['roles_created']}");

        if ($reset) {
            $this->info("Roles reiniciados a sus valores por defecto: {$result['roles_reset']}");
        }

        return self::SUCCESS;
    }
}
