<?php

namespace Tests;

use App\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\Unit;
use App\Shared\Enums\RoleName;
use App\Shared\Services\PermissionSynchronizer;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Spatie\Permission\PermissionRegistrar;

abstract class TestCase extends BaseTestCase
{
    /**
     * Crea los permisos y roles base (el catálogo real de producción) y
     * limpia la caché de Spatie. Se llama desde setUp de las pruebas que
     * usan roles.
     */
    protected function seedRoles(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(PermissionSynchronizer::class)->sync();
    }

    /**
     * Crea un usuario activo con el rol indicado. Requiere seedRoles().
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function makeUnit(string $code = 'UND'): Unit
    {
        return Unit::query()->firstOrCreate(['code' => $code], ['name' => $code]);
    }

    /** @param array<string, mixed> $attributes */
    protected function makeProduct(array $attributes = []): Product
    {
        static $n = 0;
        $n++;

        $product = new Product(array_merge([
            'sku' => 'P'.$n, 'name' => 'Producto '.$n, 'unit_id' => $this->makeUnit()->id,
            'sale_price' => 10, 'is_inventoried' => true, 'min_stock' => 0,
        ], $attributes));
        $product->save();

        return $product->refresh();
    }

    protected function makeWarehouse(string $code = 'ALM1'): Warehouse
    {
        return Warehouse::query()->firstOrCreate(['code' => $code], ['name' => 'Almacén '.$code]);
    }

    protected function userWithRole(RoleName $role, array $attributes = []): User
    {
        return User::factory()->withRole($role->value)->create($attributes);
    }
}
