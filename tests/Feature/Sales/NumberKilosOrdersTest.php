<?php

namespace Tests\Feature\Sales;

use App\Modules\CashRegister\Services\CashService;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Orders\Models\Order;
use App\Modules\Products\Models\Product;
use App\Modules\Sales\Models\Sale;
use App\Shared\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NumberKilosOrdersTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private int $warehouseId;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();

        $this->product = $this->makeProduct(['sale_price' => 48, 'weight_kg' => 10]);
        $this->warehouseId = $this->makeWarehouse()->id;
        app(StockService::class)->move($this->warehouseId, $this->product->id, 'in', MovementReason::AdjustmentIn, '50');
        $this->customer = new Customer(['document_type' => 'dni', 'document_number' => '45678912', 'name' => 'Cliente Uno', 'credit_limit' => '1000']);
        $this->customer->save();
    }

    /** @param array<string, mixed> $o */
    private function payload(array $o = []): array
    {
        return array_merge([
            'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouseId, 'sale_date' => now()->toDateString(),
            'payment_type' => 'cash', 'items' => [['product_id' => $this->product->id, 'quantity' => '3', 'unit_price' => '48.00']],
        ], $o);
    }

    private function admin(): static
    {
        return $this->actingAs($this->userWithRole(RoleName::Administrador));
    }

    public function test_la_venta_guarda_kilos_y_acepta_un_numero_propio_unico(): void
    {
        $this->admin()->post(route('sales.store'), $this->payload(['number' => 'F001-123']))->assertRedirect();
        $sale = Sale::firstOrFail();
        $this->assertSame('F001-123', $sale->number);
        $this->assertSame('30.000', (string) $sale->items()->firstOrFail()->kilos);

        $this->admin()->post(route('sales.store'), $this->payload(['number' => 'F001-123']))->assertSessionHasErrors('number');
        // Sin número propio, sigue la numeración interna V-.
        $this->admin()->post(route('sales.store'), $this->payload())->assertRedirect();
        $this->assertSame('V-000001', Sale::orderByDesc('id')->firstOrFail()->number);
    }

    public function test_se_puede_editar_el_numero_del_comprobante(): void
    {
        $this->admin()->post(route('sales.store'), $this->payload())->assertRedirect();
        $this->admin()->post(route('sales.store'), $this->payload())->assertRedirect();
        [$a, $b] = [Sale::orderBy('id')->firstOrFail(), Sale::orderByDesc('id')->firstOrFail()];

        $this->admin()->patch(route('sales.renumber', $a), ['number' => 'B001-77'])->assertSessionHasNoErrors();
        $this->assertSame('B001-77', $a->refresh()->number);
        $this->admin()->patch(route('sales.renumber', $b), ['number' => 'B001-77'])->assertSessionHasErrors('number');
        $this->actingAs($this->userWithRole(RoleName::Cajero))->patch(route('sales.renumber', $b), ['number' => 'X-1'])->assertForbidden();
    }

    public function test_el_listado_muestra_kilos_pagado_y_saldo(): void
    {
        $admin = $this->admin();
        $admin->post(route('sales.store'), $this->payload())->assertRedirect();
        $admin->post(route('sales.store'), $this->payload(['payment_type' => 'credit', 'installments' => 2, 'interval_days' => 30]))->assertRedirect();

        $rows = $admin->get(route('sales.index', ['sort' => 'sales.id', 'direction' => 'asc']))->assertOk()->viewData('page')['props']['sales']['data'];
        $this->assertSame(['144.00', '0.00', '30.000'], [$rows[0]['paid'], $rows[0]['balance'], $rows[0]['kilos']]);
        $this->assertSame(['0.00', '144.00'], [$rows[1]['paid'], $rows[1]['balance']]);
    }

    public function test_almacen_arma_un_pedido_y_caja_lo_cobra_como_venta_al_contado(): void
    {
        $this->actingAs($this->userWithRole(RoleName::EncargadoAlmacen))->post(route('orders.store'), [
            'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouseId,
            'items' => [['product_id' => $this->product->id, 'quantity' => '4']],
        ])->assertRedirect();
        $order = Order::firstOrFail();
        $this->assertSame('P-000001', $order->number);
        $this->assertSame('192.00', (string) $order->total);
        $this->assertSame(0, Sale::count()); // todavía no hay venta ni salida de stock

        // Almacén no cobra; caja sí, y solo con la caja abierta.
        $this->actingAs($this->userWithRole(RoleName::EncargadoAlmacen))->post(route('orders.charge', $order))->assertForbidden();
        $cashier = $this->userWithRole(RoleName::Cajero);
        $page = $this->actingAs($cashier)->get(route('cash.index'))->assertOk()->viewData('page');
        $this->assertSame('P-000001', $page['props']['pending_orders'][0]['number']);
        $this->actingAs($cashier)->post(route('orders.charge', $order))->assertSessionHas('error');
        $this->assertSame('pending', $order->refresh()->status);

        app(CashService::class)->open('100.00', $cashier);
        $this->actingAs($cashier)->post(route('orders.charge', $order))->assertRedirect();

        $order->refresh();
        $this->assertSame('charged', $order->status);
        $sale = Sale::firstOrFail();
        $this->assertSame($sale->id, $order->sale_id);
        $this->assertSame('cash', $sale->payment_type);
        $this->assertSame('192.00', (string) $sale->total);
        $this->assertSame('46.000', (string) StockLevel::query()->where('product_id', $this->product->id)->sum('quantity'));
        $this->actingAs($cashier)->post(route('orders.charge', $order))->assertSessionHas('error'); // no se cobra dos veces
        $this->assertSame(1, Sale::count());
    }

    public function test_un_pedido_pendiente_se_puede_anular_y_sale_de_caja(): void
    {
        $this->actingAs($this->userWithRole(RoleName::EncargadoVentas))->post(route('orders.store'), [
            'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouseId,
            'items' => [['product_id' => $this->product->id, 'quantity' => '1']],
        ])->assertRedirect();
        $order = Order::firstOrFail();
        $cashier = $this->userWithRole(RoleName::Cajero);

        $this->actingAs($cashier)->post(route('orders.cancel', $order), ['reason' => 'Cliente se retiró'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $order->refresh()->status);
        $page = $this->actingAs($cashier)->get(route('cash.index'))->viewData('page');
        $this->assertSame([], $page['props']['pending_orders']);
    }

    public function test_contado_con_pago_mixto_y_placa_y_caja_cuenta_solo_el_efectivo(): void
    {
        $this->admin()->post(route('sales.store'), $this->payload(['plate' => 'f6s974', 'pay_cash' => '100.00', 'pay_bank' => '24.00', 'pay_fise' => '20.00']))->assertSessionHasNoErrors();
        $sale = Sale::firstOrFail();
        $this->assertSame('F6S974', $sale->plate);
        $this->assertSame('100.00', (string) $sale->pay_cash);
        $this->assertSame('24.00', (string) $sale->pay_bank);
        $this->assertSame('20.00', (string) $sale->pay_fise);

        $this->admin()->post(route('sales.store'), $this->payload(['pay_cash' => '10.00']))->assertSessionHasErrors('sale');
    }

    public function test_credito_con_a_cuenta_crea_cobranza_y_queda_saldo_y_luego_pago_en_partes(): void
    {
        $this->admin()->post(route('sales.store'), $this->payload(['payment_type' => 'credit', 'installments' => 1, 'interval_days' => 30, 'pay_cash' => '44.00']))->assertSessionHasNoErrors();
        $sale = Sale::firstOrFail();
        $this->assertSame('44.00', number_format((float) $sale->installments()->sum('paid_amount'), 2, '.', ''));

        $this->admin()->post(route('collections.store'), ['sale_id' => $sale->id, 'collection_date' => now()->toDateString(), 'number' => '006740', 'bank_amount' => '50.00', 'fise_amount' => '20.00', 'bank' => 'BCP'])->assertSessionHasNoErrors();
        $c = \App\Modules\Collections\Models\Collection::where('number', '006740')->firstOrFail();
        $this->assertSame('mixed', $c->method);
        $this->assertSame('70.00', (string) $c->amount);
        $this->assertSame('114.00', (string) $sale->installments()->sum('paid_amount'));

        $this->admin()->post(route('collections.store'), ['sale_id' => $sale->id, 'collection_date' => now()->toDateString(), 'number' => '006740', 'cash_amount' => '1.00'])->assertSessionHasErrors('number');
    }

    public function test_precio_por_kilo_del_cliente_se_guarda(): void
    {
        $this->admin()->put(route('customers.update', $this->customer), ['document_type' => 'dni', 'document_number' => '45678912', 'name' => 'Cliente Uno', 'price_per_kg' => '3.9712'])->assertSessionHasNoErrors();
        $this->assertSame('3.9712', (string) $this->customer->fresh()->price_per_kg);
    }

    public function test_ci_con_balon_prestado_reporte_diario_compra_glp_y_kardex(): void
    {
        $this->admin();
        $this->post(route('plant.receipts.store'), ['receipt_date' => now()->toDateString(), 'kilos_loaded' => '1000', 'price_per_ton' => '1000'])->assertSessionHasNoErrors();
        $this->assertSame('1000.00', (string) \App\Modules\Plant\Models\GlpReceipt::firstOrFail()->amount);

        $this->post(route('sales.store'), $this->payload(['items' => [['product_id' => $this->product->id, 'quantity' => '3', 'unit_price' => '48.00', 'empties_in' => 2, 'loaned' => 1]]]))->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Modules\Containers\Models\ContainerMovement::balance($this->customer->id, $this->product->id));

        $r = app(\App\Modules\Plant\Services\PlantReportService::class)->day(now()->toDateString());
        $this->assertSame('1000.000', $r['glp']['received']);
        $this->assertSame('30.000', $r['glp']['sold']);
        $this->assertSame('0.150', $r['glp']['merma']);
        $this->assertSame('969.850', $r['glp']['closing']);
        $this->assertSame(1, (int) $r['cylinders'][0]['loaned']);

        $this->get(route('plant.report'))->assertOk();
        $this->get(route('plant.receipts'))->assertOk();
        $this->get(route('plant.kardex'))->assertOk();
        $this->get(route('plant.export', ['format' => 'csv']))->assertOk();
        $this->post(route('plant.closing'), ['closing_date' => now()->toDateString(), 'counted_kg' => '969', 'tank1_end_pct' => '55'])->assertSessionHasNoErrors();

        $sale = Sale::firstOrFail();
        $this->post(route('sales.annul', $sale), ['reason' => 'error de digitación'])->assertSessionHasNoErrors();
        $this->assertSame(0, \App\Modules\Containers\Models\ContainerMovement::balance($this->customer->id, $this->product->id));
    }
}
