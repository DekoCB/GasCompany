<?php

namespace Tests\Feature\Phase8;

use App\Modules\Containers\Models\ContainerMovement;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Reports\Services\ReportService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExtendedModulesTest extends TestCase
{
    use RefreshDatabase;

    private int $warehouseId;

    private int $productId;

    private Customer $customer;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();

        $this->productId = $this->makeProduct(['sale_price' => 100])->id;
        $this->warehouseId = $this->makeWarehouse()->id;
        app(StockService::class)->move($this->warehouseId, $this->productId, 'in', MovementReason::AdjustmentIn, '50');

        $this->customer = new Customer(['document_type' => 'dni', 'document_number' => '45678912', 'name' => 'Cliente Uno', 'credit_limit' => '1000']);
        $this->customer->save();
        $this->supplier = new Supplier(['document_type' => 'ruc', 'document_number' => '20415747986', 'name' => 'Proveedor Uno']);
        $this->supplier->save();
    }

    private function admin()
    {
        return $this->userWithRole(RoleName::Administrador);
    }

    private function creditPurchase($user): Purchase
    {
        $this->actingAs($user)->post(route('purchases.store'), [
            'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->warehouseId, 'purchase_date' => now()->toDateString(),
            'payment_type' => 'credit', 'due_date' => now()->addDays(30)->toDateString(),
            'items' => [['product_id' => $this->productId, 'quantity' => '10', 'unit_cost' => '60']],
        ])->assertSessionHasNoErrors();
        $purchase = Purchase::query()->firstOrFail();
        $this->actingAs($user)->post(route('purchases.receive', $purchase))->assertSessionHasNoErrors();

        return $purchase->refresh();
    }

    public function test_supplier_payments_reduce_balance_and_block_annulment(): void
    {
        $user = $this->admin();
        $purchase = $this->creditPurchase($user);
        $pay = fn (string $amount) => $this->actingAs($user)->post(route('payables.pay', $purchase), ['amount' => $amount, 'method' => 'transfer', 'payment_date' => now()->toDateString()]);

        $pay('700')->assertSessionHasErrors('amount');
        $pay('250')->assertSessionHasNoErrors();
        $this->assertSame('250.00', $purchase->refresh()->paid_amount);
        $this->actingAs($user)->get(route('payables.index'))->assertOk()->assertInertia(fn ($p) => $p->where('summary.pending', '350.00'));
        $this->actingAs($user)->post(route('purchases.annul', $purchase), ['reason' => 'Error de registro'])->assertSessionHasErrors('reason');

        $this->actingAs($this->userWithRole(RoleName::Cajero))->get(route('payables.index'))->assertForbidden();
    }

    public function test_containers_cannot_return_more_than_lent(): void
    {
        $user = $this->admin();
        $send = fn (string $type, int $qty) => $this->actingAs($user)->post(route('containers.store'), [
            'customer_id' => $this->customer->id, 'product_id' => $this->productId, 'type' => $type, 'quantity' => $qty, 'movement_date' => now()->toDateString(),
        ]);

        $send('loan', 5)->assertSessionHasNoErrors();
        $send('return', 6)->assertSessionHasErrors('quantity');
        $send('return', 2)->assertSessionHasNoErrors();
        $this->assertSame(3, ContainerMovement::balance($this->customer->id, $this->productId));
        $this->actingAs($user)->get(route('containers.index'))->assertOk()->assertInertia(fn ($p) => $p->where('total', 3));
    }

    public function test_documents_exports_detail_pages_and_reports(): void
    {
        $user = $this->admin();
        $purchase = $this->creditPurchase($user);
        $this->actingAs($user)->post(route('sales.store'), [
            'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouseId, 'sale_date' => now()->toDateString(), 'payment_type' => 'credit',
            'installments' => 2, 'interval_days' => 30, 'items' => [['product_id' => $this->productId, 'quantity' => '2', 'unit_price' => '100']],
        ])->assertSessionHasNoErrors();
        $sale = Sale::query()->firstOrFail();
        $this->actingAs($user)->post(route('collections.store'), ['sale_id' => $sale->id, 'amount' => '50', 'method' => 'cash', 'collection_date' => now()->toDateString()])->assertSessionHasNoErrors();

        foreach ([route('sales.pdf', $sale), route('purchases.pdf', $purchase), route('collections.pdf', \App\Modules\Collections\Models\Collection::query()->value('id'))] as $url) {
            $this->actingAs($user)->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        }

        foreach (['clientes', 'productos', 'proveedores', 'existencias', 'kardex', 'ventas', 'compras', 'cobranzas', 'cuentas-por-pagar', 'envases', 'auditoria'] as $list) {
            foreach (['csv', 'xlsx', 'pdf'] as $format) {
                $this->actingAs($user)->get(route('lists.export', ['list' => $list, 'format' => $format]))->assertOk();
            }
        }

        $this->actingAs($user)->get(route('customers.show', $this->customer))->assertOk()->assertInertia(fn ($p) => $p->where('debt.pending', '150.00'));
        $this->actingAs($user)->get(route('suppliers.show', $this->supplier))->assertOk()->assertInertia(fn ($p) => $p->where('totals.pending', '600.00'));

        foreach (array_keys(ReportService::TYPES) as $type) {
            $this->actingAs($user)->get(route('reports.index', ['type' => $type]))->assertOk();
            $this->actingAs($user)->get(route('reports.export', ['type' => $type, 'format' => 'pdf']))->assertOk();
        }

        // Margen: 2 unidades vendidas a 100 con costo promedio 60.
        $this->actingAs($user)->get(route('reports.index', ['type' => 'margin']))->assertInertia(fn ($p) => $p->where('report.totals.margin', '80.00'));
    }

    public function test_exports_require_their_permission(): void
    {
        $cashier = $this->userWithRole(RoleName::Cajero);

        $this->actingAs($cashier)->get(route('lists.export', 'clientes'))->assertForbidden();
        $this->actingAs($cashier)->get(route('lists.export', 'auditoria'))->assertForbidden();
        $this->actingAs($cashier)->get('/exportar/no-existe')->assertNotFound();
    }
}
