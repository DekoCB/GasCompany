<?php

namespace Tests\Feature\Purchases;

use App\Models\ActivityLog;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
    }

    private function supplier(): Supplier
    {
        return Supplier::query()->firstOrCreate(
            ['document_type' => 'ruc', 'document_number' => '20415747986'],
            ['name' => 'Proveedor SAC'],
        );
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $items, array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->supplier()->id,
            'warehouse_id' => $this->makeWarehouse()->id,
            'purchase_date' => now()->toDateString(),
            'supplier_document' => 'F001-123',
            'items' => $items,
        ], $overrides);
    }

    private function stockOf(int $product): string
    {
        return (string) StockLevel::query()->where('product_id', $product)->sum('quantity');
    }

    /** Crea una compra en borrador como administrador y la devuelve. */
    private function draft(int $productId, string $qty = '8', string $cost = '1'): Purchase
    {
        $this->actingAs($this->userWithRole(RoleName::Administrador))
            ->post(route('purchases.store'), $this->payload([['product_id' => $productId, 'quantity' => $qty, 'unit_cost' => $cost]]));

        return Purchase::query()->latest('id')->firstOrFail();
    }

    public function test_crea_borrador_con_total_exacto_sin_tocar_stock(): void
    {
        $p1 = $this->makeProduct();
        $p2 = $this->makeProduct();

        $this->actingAs($this->userWithRole(RoleName::Administrador))->post(route('purchases.store'), $this->payload([
            ['product_id' => $p1->id, 'quantity' => '3', 'unit_cost' => '10.3333'],
            ['product_id' => $p2->id, 'quantity' => '1.5', 'unit_cost' => '2.50'],
        ]))->assertRedirect();

        $purchase = Purchase::firstOrFail();
        $this->assertSame('draft', $purchase->status);
        $this->assertSame(sprintf('C-%06d', $purchase->id), $purchase->number);
        $this->assertSame('34.75', (string) $purchase->total); // 30.9999 → 31.00, más 3.75
        $this->assertSame(0, StockMovement::count());
    }

    public function test_recibir_ingresa_stock_una_sola_vez(): void
    {
        $p = $this->makeProduct();
        $purchase = $this->draft($p->id, '12', '5');

        $this->post(route('purchases.receive', $purchase))->assertSessionHas('success');
        $this->assertSame('12.000', $this->stockOf($p->id));
        $this->assertSame('received', $purchase->refresh()->status);

        $this->post(route('purchases.receive', $purchase))->assertSessionHas('error');
        $this->assertSame('12.000', $this->stockOf($p->id));
        $this->assertSame(1, StockMovement::count());
        $this->assertTrue(ActivityLog::where('event', 'purchase.received')->exists());
    }

    public function test_una_compra_recibida_no_se_edita(): void
    {
        $p = $this->makeProduct();
        $purchase = $this->draft($p->id, '1');
        $this->post(route('purchases.receive', $purchase));

        $payload = $this->payload([['product_id' => $p->id, 'quantity' => '9', 'unit_cost' => '1']]);
        $this->put(route('purchases.update', $purchase), $payload)->assertSessionHasErrors('purchase');
        $this->get(route('purchases.edit', $purchase))->assertRedirect(route('purchases.show', $purchase));
        $this->assertSame('1.000', (string) $purchase->items()->firstOrFail()->quantity);
    }

    public function test_un_borrador_se_puede_editar(): void
    {
        $p = $this->makeProduct();
        $purchase = $this->draft($p->id, '1', '2');

        $this->put(route('purchases.update', $purchase), $this->payload([['product_id' => $p->id, 'quantity' => '4', 'unit_cost' => '2.5']]))
            ->assertSessionHasNoErrors();

        $this->assertSame('10.00', (string) $purchase->refresh()->total);
        $this->assertSame(1, $purchase->items()->count());
    }

    public function test_anular_una_compra_recibida_compensa_el_stock(): void
    {
        $p = $this->makeProduct();
        $purchase = $this->draft($p->id);
        $this->post(route('purchases.receive', $purchase));

        $this->post(route('purchases.annul', $purchase), ['reason' => 'Proveedor devolvió'])->assertSessionHas('success');

        $this->assertSame('0.000', $this->stockOf($p->id));
        $this->assertSame('annulled', $purchase->refresh()->status);
        $this->assertSame(2, StockMovement::count(), 'El ingreso original se conserva y se agrega la compensación.');
        $this->assertSame(MovementReason::PurchaseAnnulment, StockMovement::orderByDesc('id')->firstOrFail()->reason);

        $this->post(route('purchases.annul', $purchase), ['reason' => 'otra vez'])->assertSessionHasErrors('reason');
    }

    public function test_no_se_anula_si_el_stock_ya_se_consumio(): void
    {
        $p = $this->makeProduct();
        $purchase = $this->draft($p->id);
        $this->post(route('purchases.receive', $purchase));
        app(StockService::class)->move($purchase->warehouse_id, $p->id, 'out', MovementReason::AdjustmentOut, '5');

        $this->post(route('purchases.annul', $purchase), ['reason' => 'Error del proveedor'])->assertSessionHasErrors('reason');

        $this->assertSame('received', $purchase->refresh()->status);
        $this->assertSame('3.000', $this->stockOf($p->id));
    }

    public function test_anular_un_borrador_no_genera_movimientos(): void
    {
        $p = $this->makeProduct();
        $purchase = $this->draft($p->id);

        $this->post(route('purchases.annul', $purchase), ['reason' => 'Pedido cancelado'])->assertSessionHas('success');

        $this->assertSame(0, StockMovement::count());
        $this->assertSame('annulled', $purchase->refresh()->status);
    }

    public function test_validaciones_del_detalle(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);
        $p = $this->makeProduct();
        $service = $this->makeProduct(['is_inventoried' => false]);
        $inactive = $this->makeProduct();
        $inactive->forceFill(['is_active' => false])->save();

        $line = fn (int $id, mixed $qty = 1, mixed $cost = 1) => ['product_id' => $id, 'quantity' => $qty, 'unit_cost' => $cost];

        $cases = [
            'sin items' => [[], 'items'],
            'producto repetido' => [[$line($p->id), $line($p->id)], 'items.1.product_id'],
            'cantidad cero' => [[$line($p->id, 0)], 'items.0.quantity'],
            'costo negativo' => [[$line($p->id, 1, -1)], 'items.0.unit_cost'],
            'producto sin control de stock' => [[$line($service->id)], 'items.0.product_id'],
            'producto inactivo' => [[$line($inactive->id)], 'items.0.product_id'],
            'demasiados decimales' => [[$line($p->id, '1.0001')], 'items.0.quantity'],
        ];

        foreach ($cases as $label => [$items, $field]) {
            $this->actingAs($admin)->post(route('purchases.store'), $this->payload($items))->assertSessionHasErrors($field, "Caso: {$label}");
        }

        $this->post(route('purchases.store'), $this->payload([$line($p->id)], ['purchase_date' => now()->addDay()->toDateString()]))
            ->assertSessionHasErrors('purchase_date');
        $this->assertSame(0, Purchase::count());
    }

    public function test_permisos_por_rol(): void
    {
        $p = $this->makeProduct();
        $payload = $this->payload([['product_id' => $p->id, 'quantity' => '2', 'unit_cost' => '1']]);

        $this->actingAs($this->userWithRole(RoleName::Cajero))->get(route('purchases.index'))->assertForbidden();
        $this->post(route('purchases.store'), $payload)->assertForbidden();

        // El encargado de compras crea, pero no aprueba la recepción ni anula.
        $this->actingAs($this->userWithRole(RoleName::EncargadoCompras))->post(route('purchases.store'), $payload)->assertRedirect();
        $purchase = Purchase::firstOrFail();
        $this->post(route('purchases.receive', $purchase))->assertForbidden();
        $this->post(route('purchases.annul', $purchase), ['reason' => 'prueba de permisos'])->assertForbidden();
        $this->assertSame(0, StockMovement::count());
    }

    public function test_el_listado_y_el_detalle_cargan(): void
    {
        $p = $this->makeProduct();
        $purchase = $this->draft($p->id, '2');

        $this->get(route('purchases.index', ['search' => 'Proveedor', 'status' => 'draft']))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Purchases/Index')->has('purchases.data', 1));
        $this->get(route('purchases.index', ['sort' => 'DROP TABLE', 'direction' => 'sideways']))->assertOk();
        $this->get(route('purchases.show', $purchase))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Purchases/Show')->has('purchase.items', 1));
    }
}
