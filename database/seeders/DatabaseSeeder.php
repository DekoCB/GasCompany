<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Datos mínimos para operar. Es idempotente: se puede ejecutar varias
     * veces sin duplicar ni sobrescribir ajustes hechos por el cliente.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            SystemParametersSeeder::class,
            CompanySettingsSeeder::class,
            CatalogDefaultsSeeder::class,
            InitialAdminSeeder::class,
        ]);
    }
}
