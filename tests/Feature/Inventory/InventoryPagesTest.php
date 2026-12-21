<?php

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockService;
use App\Shared\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
    }

    public function test_ajuste_exige_motivo_y_actualiza_stock(): void
    {
        $w = $this->makeWarehouse();
        $p = $this->makeProduct();
        $base = ['warehouse_id' => $w->id, 'product_id' => $p->id, 'direction' => 'in', 'quantity' => '7.5'];

        $this->actingAs($this->userWithRole(RoleName::EncargadoAlmacen))
            ->post(route('inventory.adjustments.store'), $base)->assertSessionHasErrors('notes');
        $this->post(route('inventory.adjustments.store'), [...$base, 'notes' => 'Inventario inicial'])->assertSessionHasNoErrors();
        $this->assertSame('7.500', (string) StockLevel::firstOrFail()->quantity);

        $this->post(route('inventory.adjustments.store'), [...$base, 'direction' => 'out', 'quantity' => '9', 'notes' => 'Merma detectada'])
            ->assertSessionHasErrors('quantity');
        $this->assertSame('7.500', (string) StockLevel::firstOrFail()->quantity);
    }

    public function test_revertir_requiere_permiso_de_anulacion_y_solo_ajustes(): void
    {
        $w = $this->makeWarehouse();
        $p = $this->makeProduct();
        $service = app(StockService::class);
        $adjust = $service->move($w->id, $p->id, 'in', MovementReason::AdjustmentIn, '3');
        $purchase = $service->move($w->id, $p->id, 'in', MovementReason::Purchase, '3');

        // El encargado de almacén no tiene inventory.annul.
        $this->actingAs($this->userWithRole(RoleName::EncargadoAlmacen))
            ->post(route('inventory.movements.reverse', $adjust), ['reason' => 'Error de conteo'])->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::Administrador));
        $this->post(route('inventory.movements.reverse', $purchase), ['reason' => 'Intento indebido'])->assertSessionHasErrors('reason');
        $this->post(route('inventory.movements.reverse', $adjust), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post(route('inventory.movements.reverse', $adjust), ['reason' => 'Error de conteo'])->assertSessionHasNoErrors();
        $this->assertSame('3.000', (string) StockLevel::firstOrFail()->quantity);
        $this->post(route('inventory.movements.reverse', $adjust), ['reason' => 'Otra vez más'])->assertSessionHasErrors('reason');
        $this->assertSame(3, StockMovement::count());
    }

    public function test_transferencia_desde_la_interfaz(): void
    {
        $a = $this->makeWarehouse('A');
        $b = $this->makeWarehouse('B');
        $p = $this->makeProduct();
        app(StockService::class)->move($a->id, $p->id, 'in', MovementReason::AdjustmentIn, '5');
        $this->actingAs($this->userWithRole(RoleName::EncargadoAlmacen));

        $this->post(route('inventory.transfers.store'), ['from_warehouse_id' => $a->id, 'to_warehouse_id' => $a->id, 'product_id' => $p->id, 'quantity' => 1])
            ->assertSessionHasErrors('to_warehouse_id');
        $this->post(route('inventory.transfers.store'), ['from_warehouse_id' => $a->id, 'to_warehouse_id' => $b->id, 'product_id' => $p->id, 'quantity' => 9])
            ->assertSessionHasErrors('quantity');
        $this->post(route('inventory.transfers.store'), ['from_warehouse_id' => $a->id, 'to_warehouse_id' => $b->id, 'product_id' => $p->id, 'quantity' => 2])
            ->assertSessionHasNoErrors();

        $this->assertSame('3.000', (string) StockLevel::where('warehouse_id', $a->id)->value('quantity'));
        $this->assertSame('2.000', (string) StockLevel::where('warehouse_id', $b->id)->value('quantity'));
    }

    public function test_existencias_y_kardex_cargan_con_filtros(): void
    {
        $w = $this->makeWarehouse();
        $p = $this->makeProduct(['min_stock' => '10']);
        app(StockService::class)->move($w->id, $p->id, 'in', MovementReason::AdjustmentIn, '4');
        $this->actingAs($this->userWithRole(RoleName::EncargadoVentas)); // solo lectura de inventario

        $this->get(route('inventory.stock', ['low' => 1]))->assertOk()
            ->assertInertia(fn ($page) => $page->has('levels.data', 1)->where('levels.data.0.is_low', true));
        $this->get(route('inventory.stock', ['sort' => 'x;DROP', 'warehouse' => 'abc']))->assertOk();
        $this->get(route('inventory.kardex', ['product' => $p->id]))->assertOk()
            ->assertInertia(fn ($page) => $page->has('movements.data', 1));

        $this->get(route('inventory.adjustments.create'))->assertForbidden();
        $this->get(route('inventory.transfers.create'))->assertForbidden();
    }

    public function test_el_menu_muestra_los_modulos_segun_permisos(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Cajero))->get('/dashboard')->assertInertia(function ($page) {
            $titles = collect($page->toArray()['props']['navigation'])->flatMap(fn ($g) => collect($g['items'])->pluck('title'))->all();
            $this->assertContains('Clientes', $titles);
            $this->assertNotContains('Compras', $titles);
            $this->assertNotContains('Facturación electrónica', $titles);
        });
    }
}
