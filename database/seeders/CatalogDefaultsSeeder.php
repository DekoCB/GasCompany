<?php

namespace Database\Seeders;

use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Products\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * Valores iniciales neutros (no específicos del negocio): unidades de medida
 * genéricas y un almacén principal. Idempotente: no pisa lo que el cliente edite.
 */
class CatalogDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([['UND', 'Unidad'], ['KG', 'Kilogramo'], ['LT', 'Litro'], ['CJA', 'Caja']] as [$code, $name]) {
            Unit::query()->firstOrCreate(['code' => $code], ['name' => $name]);
        }

        Warehouse::query()->firstOrCreate(['code' => 'PRINCIPAL'], ['name' => 'Almacén principal']);
    }
}
