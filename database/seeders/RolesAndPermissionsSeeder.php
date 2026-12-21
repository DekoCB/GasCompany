<?php

namespace Database\Seeders;

use App\Shared\Services\PermissionSynchronizer;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $result = app(PermissionSynchronizer::class)->sync();

        $this->command?->info(sprintf(
            'Permisos creados: %d · Roles creados: %d',
            $result['permissions_created'],
            $result['roles_created'],
        ));
    }
}
