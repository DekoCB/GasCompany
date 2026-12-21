<?php

namespace Tests\Feature\Masters;

use App\Models\ActivityLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductCategory;
use App\Modules\Products\Models\Unit;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
    }

    /**
     * @param  array<string, mixed>  $o
     * @return array<string, mixed>
     */
    private function customer(array $o = []): array
    {
        return array_merge(['document_type' => 'dni', 'document_number' => '45678912', 'name' => 'Juan Pérez', 'credit_limit' => '1500.50'], $o);
    }

    // ---- Clientes / proveedores ---------------------------------------------

    public function test_crea_cliente_con_auditoria_y_limite_decimal(): void
    {
        $this->actingAs($this->userWithRole(RoleName::EncargadoVentas))
            ->post(route('customers.store'), $this->customer())->assertRedirect(route('customers.index'));

        $c = Customer::firstOrFail();
        $this->assertSame('1500.50', (string) $c->credit_limit);
        $this->assertTrue((bool) $c->fresh()->is_active);
        $this->assertTrue(ActivityLog::where('event', 'customer.created')->exists());
    }

    public function test_valida_documento_segun_tipo_y_unicidad(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Administrador));

        $cases = [
            ['dni', '1234', 'DNI corto'],
            ['dni', '1234567A', 'DNI con letra'],
            ['ruc', '20415747985', 'RUC con dígito verificador errado'],
            ['ce', '123', 'CE corto'],
            ['other', '#', 'otro inválido'],
        ];
        foreach ($cases as [$type, $number, $label]) {
            $this->post(route('customers.store'), $this->customer(['document_type' => $type, 'document_number' => $number]))
                ->assertSessionHasErrors('document_number', "Caso: {$label}");
        }

        $this->post(route('customers.store'), $this->customer(['document_type' => 'ruc', 'document_number' => '20415747986']))->assertSessionHasNoErrors();
        $this->post(route('customers.store'), $this->customer(['document_type' => 'ruc', 'document_number' => '20415747986', 'name' => 'Otro']))
            ->assertSessionHasErrors('document_number');
        // El mismo número con otro tipo de documento no es duplicado.
        $this->post(route('customers.store'), $this->customer(['document_type' => 'other', 'document_number' => '20415747986']))->assertSessionHasNoErrors();
        // Normaliza espacios y minúsculas.
        $this->post(route('customers.store'), $this->customer(['document_type' => 'ce', 'document_number' => ' ab 1234567 ']))->assertSessionHasNoErrors();
        $this->assertTrue(Customer::where('document_number', 'AB1234567')->exists());

        $this->post(route('customers.store'), $this->customer(['document_number' => '11111111', 'credit_limit' => '-5']))->assertSessionHasErrors('credit_limit');
        $this->post(route('customers.store'), $this->customer(['document_number' => '22222222', 'email' => 'no-es-correo']))->assertSessionHasErrors('email');
    }

    public function test_editar_cliente_conserva_su_propio_documento_y_audita_campos(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Administrador))->post(route('customers.store'), $this->customer());
        $c = Customer::firstOrFail();

        $this->put(route('customers.update', $c), $this->customer(['name' => 'Juan P. Actualizado']))->assertSessionHasNoErrors();

        $this->assertSame('Juan P. Actualizado', $c->refresh()->name);
        $log = ActivityLog::where('event', 'customer.updated')->firstOrFail();
        $this->assertSame(['name'], $log->properties['fields']);
    }

    public function test_desactivar_cliente_y_permisos(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Administrador))->post(route('customers.store'), $this->customer());
        $c = Customer::firstOrFail();

        $this->patch(route('customers.toggle-active', $c))->assertSessionHas('success');
        $this->assertFalse((bool) $c->fresh()->is_active);

        // Cajero: puede ver, no crear ni editar. Almacén: ni siquiera ve clientes.
        $this->actingAs($this->userWithRole(RoleName::Cajero))->get(route('customers.index'))->assertOk();
        $this->post(route('customers.store'), $this->customer(['document_number' => '99999999']))->assertForbidden();
        $this->put(route('customers.update', $c), $this->customer())->assertForbidden();
        $this->patch(route('customers.toggle-active', $c))->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::EncargadoAlmacen))->get(route('customers.index'))->assertForbidden();
        $this->assertSame(1, Customer::count());
    }

    public function test_listado_busca_filtra_y_trata_comodines_como_texto(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Administrador));
        foreach ([['45678912', 'Ana Torres'], ['11223344', 'Beto 100% Gas']] as [$doc, $name]) {
            $this->post(route('customers.store'), $this->customer(['document_number' => $doc, 'name' => $name]));
        }

        $this->get(route('customers.index', ['search' => 'Torres']))->assertInertia(fn ($p) => $p->has('customers.data', 1));
        $this->get(route('customers.index', ['search' => '%']))->assertInertia(fn ($p) => $p->has('customers.data', 1));
        $this->get(route('customers.index', ['search' => '1122']))->assertInertia(fn ($p) => $p->has('customers.data', 1));
        $this->get(route('customers.index', ['status' => 'inactive']))->assertInertia(fn ($p) => $p->has('customers.data', 0));
    }

    public function test_proveedores_siguen_las_mismas_reglas(): void
    {
        $payload = ['document_type' => 'ruc', 'document_number' => '20415747986', 'name' => 'Gas Andino SAC'];

        $this->actingAs($this->userWithRole(RoleName::EncargadoCompras))
            ->post(route('suppliers.store'), $payload)->assertRedirect(route('suppliers.index'));
        $this->post(route('suppliers.store'), $payload)->assertSessionHasErrors('document_number');
        $this->post(route('suppliers.store'), [...$payload, 'document_number' => '20415747985'])->assertSessionHasErrors('document_number');

        $supplier = Supplier::firstOrFail();
        $this->put(route('suppliers.update', $supplier), [...$payload, 'name' => 'Gas Andino EIRL'])->assertSessionHasNoErrors();
        $this->patch(route('suppliers.toggle-active', $supplier))->assertSessionHas('success');
        $this->assertFalse((bool) $supplier->fresh()->is_active);

        $this->actingAs($this->userWithRole(RoleName::Cajero))->get(route('suppliers.index'))->assertForbidden();
    }

    // ---- Productos -----------------------------------------------------------

    /**
     * @param  array<string, mixed>  $o
     * @return array<string, mixed>
     */
    private function product(array $o = []): array
    {
        return array_merge([
            'sku' => 'bal-10', 'name' => 'Producto de prueba', 'unit_id' => $this->makeUnit()->id,
            'sale_price' => '49.90', 'is_inventoried' => true, 'min_stock' => '5',
        ], $o);
    }

    public function test_crea_producto_con_sku_normalizado_y_unico(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Administrador));

        $this->post(route('products.store'), $this->product())->assertRedirect(route('products.index'));
        $p = Product::firstOrFail();
        $this->assertSame('BAL-10', $p->sku);
        $this->assertSame('49.90', (string) $p->sale_price);

        $this->post(route('products.store'), $this->product(['sku' => 'BAL-10']))->assertSessionHasErrors('sku');
        $this->post(route('products.store'), $this->product(['sku' => 'mal sku!']))->assertSessionHasErrors('sku');
        $this->post(route('products.store'), $this->product(['sku' => 'X1', 'sale_price' => '-1']))->assertSessionHasErrors('sale_price');
        $this->post(route('products.store'), $this->product(['sku' => 'X2', 'unit_id' => 9999]))->assertSessionHasErrors('unit_id');
        $this->post(route('products.store'), $this->product(['sku' => 'X3', 'category_id' => 9999]))->assertSessionHasErrors('category_id');
    }

    public function test_no_se_quita_el_control_de_stock_si_hay_movimientos(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Administrador));
        $p = $this->makeProduct(['sku' => 'ABC']);
        app(StockService::class)->move($this->makeWarehouse()->id, $p->id, 'in', MovementReason::AdjustmentIn, '1');

        $this->put(route('products.update', $p), $this->product(['sku' => 'ABC', 'is_inventoried' => false]))->assertSessionHasErrors('is_inventoried');
        $this->assertTrue($p->refresh()->is_inventoried);
        $this->assertSame(1, StockMovement::count());
    }

    public function test_categorias_y_unidades(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Administrador));

        $this->post(route('categories.store'), ['name' => 'Accesorios'])->assertSessionHasNoErrors();
        $this->post(route('categories.store'), ['name' => 'Accesorios'])->assertSessionHasErrors('name');
        $this->post(route('units.store'), ['code' => 'bls', 'name' => 'Bolsa'])->assertSessionHasNoErrors();
        $this->assertTrue(Unit::where('code', 'BLS')->exists());
        $this->post(route('units.store'), ['code' => 'BLS', 'name' => 'Otra'])->assertSessionHasErrors('code');

        $cat = ProductCategory::firstOrFail();
        $this->put(route('categories.update', $cat), ['name' => 'Accesorios'])->assertSessionHasNoErrors(); // su propio nombre
        $this->patch(route('categories.toggle-active', $cat))->assertSessionHas('success');
        $this->get(route('catalogs.index'))->assertOk();

        $this->actingAs($this->userWithRole(RoleName::EncargadoAlmacen))->get(route('catalogs.index'))->assertOk();
        $this->post(route('categories.store'), ['name' => 'Nueva'])->assertForbidden();
        $this->post(route('units.store'), ['code' => 'ZZ', 'name' => 'Z'])->assertForbidden();
    }

    // ---- Almacenes -----------------------------------------------------------

    public function test_almacenes_requieren_configurar_y_no_se_desactivan_con_stock(): void
    {
        $this->actingAs($this->userWithRole(RoleName::EncargadoAlmacen))->get(route('warehouses.index'))->assertOk();
        $this->post(route('warehouses.store'), ['code' => 'ALM2', 'name' => 'Secundario'])->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::Administrador));
        $this->post(route('warehouses.store'), ['code' => 'alm2', 'name' => 'Secundario'])->assertSessionHasNoErrors();
        $this->post(route('warehouses.store'), ['code' => 'ALM2', 'name' => 'Duplicado'])->assertSessionHasErrors('code');

        $w = Warehouse::firstOrFail();
        $this->assertSame('ALM2', $w->code);

        $p = $this->makeProduct();
        app(StockService::class)->move($w->id, $p->id, 'in', MovementReason::AdjustmentIn, '2');
        $this->patch(route('warehouses.toggle-active', $w))->assertSessionHasErrors('warehouse');
        $this->assertTrue((bool) $w->fresh()->is_active);
    }
}
