<?php

namespace Tests\Feature\Sales;

use App\Models\ActivityLog;
use App\Models\SystemParameter;
use App\Modules\Collections\Models\Collection;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Products\Models\Product;
use App\Modules\Sales\Models\Installment;
use App\Modules\Sales\Models\Sale;
use App\Shared\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesCreditCollectionsTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private int $warehouseId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();

        $this->product = $this->makeProduct(['sale_price' => 100]);
        $this->warehouseId = $this->makeWarehouse()->id;
        app(StockService::class)->move($this->warehouseId, $this->product->id, 'in', MovementReason::AdjustmentIn, '50');
    }

    private function customer(string $limit = '1000', string $doc = '45678912'): Customer
    {
        $c = new Customer(['document_type' => 'dni', 'document_number' => $doc, 'name' => 'Cliente '.$doc, 'credit_limit' => $limit]);
        $c->save();

        return $c;
    }

    /**
     * @param  array<string, mixed>  $o
     * @return array<string, mixed>
     */
    private function payload(Customer $customer, array $o = []): array
    {
        return array_merge([
            'customer_id' => $customer->id,
            'warehouse_id' => $this->warehouseId,
            'sale_date' => now()->toDateString(),
            'payment_type' => 'cash',
            'items' => [['product_id' => $this->product->id, 'quantity' => '1', 'unit_price' => '100.00']],
        ], $o);
    }

    private function stock(): string
    {
        return (string) StockLevel::query()->where('product_id', $this->product->id)->sum('quantity');
    }

    private function credit(array $o = []): array
    {
        return ['payment_type' => 'credit', 'installments' => 3, 'interval_days' => 30, ...$o];
    }

    private function admin(): static
    {
        return $this->actingAs($this->userWithRole(RoleName::Administrador));
    }

    // ---- Ventas al contado ---------------------------------------------------

    public function test_venta_al_contado_descuenta_stock_y_no_genera_cuotas(): void
    {
        $this->admin()->post(route('sales.store'), $this->payload($this->customer(), [
            'items' => [['product_id' => $this->product->id, 'quantity' => '2.5', 'unit_price' => '10.30']],
        ]))->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertSame('V-000001', $sale->number);
        $this->assertSame('25.75', (string) $sale->total);
        $this->assertSame('47.500', $this->stock());
        $this->assertSame(0, Installment::count());
        $this->assertSame(MovementReason::Sale, StockMovement::orderByDesc('id')->firstOrFail()->reason);
    }

    public function test_sin_stock_no_queda_nada_registrado(): void
    {
        $this->admin()->post(route('sales.store'), $this->payload($this->customer(), [
            'items' => [['product_id' => $this->product->id, 'quantity' => '51', 'unit_price' => '1']],
        ]))->assertSessionHasErrors('items');

        $this->assertSame(0, Sale::count());
        $this->assertSame('50.000', $this->stock());
    }

    public function test_un_servicio_se_vende_sin_mover_stock(): void
    {
        $service = $this->makeProduct(['is_inventoried' => false]);

        $this->admin()->post(route('sales.store'), $this->payload($this->customer(), [
            'items' => [['product_id' => $service->id, 'quantity' => 1, 'unit_price' => '30']],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(1, Sale::count());
        $this->assertSame(1, StockMovement::count(), 'Solo el ingreso inicial del setUp.');
    }

    public function test_anular_venta_devuelve_el_stock(): void
    {
        $this->admin()->post(route('sales.store'), $this->payload($this->customer()));
        $sale = Sale::firstOrFail();
        $this->assertSame('49.000', $this->stock());

        $this->post(route('sales.annul', $sale), ['reason' => 'Error de digitación'])->assertSessionHas('success');

        $this->assertSame('50.000', $this->stock());
        $this->assertSame('annulled', $sale->refresh()->status);
        $this->post(route('sales.annul', $sale), ['reason' => 'Otra vez más'])->assertSessionHasErrors('reason');
        $this->assertSame('50.000', $this->stock());
    }

    // ---- Ventas a crédito ----------------------------------------------------

    public function test_credito_genera_cuotas_iguales_y_la_ultima_absorbe_el_redondeo(): void
    {
        $this->admin()->post(route('sales.store'), $this->payload($this->customer('1000'), $this->credit()));

        $sale = Sale::firstOrFail();
        $installments = $sale->installments;
        $this->assertSame(['33.33', '33.33', '33.34'], $installments->map(fn ($i) => (string) $i->amount)->all());
        $this->assertSame('100.00', $installments->reduce(fn ($t, $i) => bcadd($t, (string) $i->amount, 2), '0'));
        $this->assertSame(now()->addDays(30)->toDateString(), $installments[0]->due_date->toDateString());
        $this->assertSame(now()->addDays(90)->toDateString(), $installments[2]->due_date->toDateString());
    }

    public function test_el_limite_de_credito_se_valida_con_el_saldo_pendiente(): void
    {
        $customer = $this->customer('150');
        $this->admin()->post(route('sales.store'), $this->payload($customer, $this->credit()))->assertSessionHasNoErrors();

        // Saldo 100 + 100 nueva > 150
        $this->post(route('sales.store'), $this->payload($customer, $this->credit()))->assertSessionHasErrors('credit');

        $this->assertSame(1, Sale::count());
        $this->assertSame('49.000', $this->stock(), 'La venta rechazada no debe descontar stock.');
    }

    public function test_limite_cero_significa_sin_credito(): void
    {
        $this->admin()->post(route('sales.store'), $this->payload($this->customer('0'), $this->credit()))->assertSessionHasErrors('credit');
        $this->assertSame(0, Sale::count());
    }

    public function test_exceso_solo_con_autorizacion_y_queda_marcado(): void
    {
        $customer = $this->customer('0');

        // Encargado de ventas: no tiene credits.approve, aunque marque la casilla.
        $this->actingAs($this->userWithRole(RoleName::EncargadoVentas))
            ->post(route('sales.store'), $this->payload($customer, $this->credit(['limit_override' => true])))->assertSessionHasErrors('credit');
        $this->assertSame(0, Sale::count());

        // Administrador: sin marcar la casilla tampoco pasa; marcándola, sí.
        $this->admin()->post(route('sales.store'), $this->payload($customer, $this->credit()))->assertSessionHasErrors('credit');
        $this->post(route('sales.store'), $this->payload($customer, $this->credit(['limit_override' => true])))->assertSessionHasNoErrors();

        $this->assertTrue(Sale::firstOrFail()->limit_override);
        $this->assertTrue(ActivityLog::where('event', 'sale.created')->latest('id')->firstOrFail()->properties['limit_override']);
    }

    public function test_el_parametro_puede_prohibir_el_exceso(): void
    {
        SystemParameter::query()->updateOrCreate(
            ['key' => 'credit.allow_exceed_limit_with_approval'],
            ['value' => '0', 'type' => 'boolean', 'group' => 'Créditos', 'label' => 'x'],
        );

        $this->admin()->post(route('sales.store'), $this->payload($this->customer('0'), $this->credit(['limit_override' => true])))
            ->assertSessionHasErrors('credit');
        $this->assertSame(0, Sale::count());
    }

    public function test_validaciones_de_la_venta(): void
    {
        $customer = $this->customer();
        $inactive = $this->customer('0', '11111111');
        $inactive->forceFill(['is_active' => false])->save();
        $line = fn ($id = null, $q = 1, $p = 10) => ['product_id' => $id ?? $this->product->id, 'quantity' => $q, 'unit_price' => $p];

        $cases = [
            'cliente inactivo' => [$this->payload($inactive), 'customer_id'],
            'fecha futura' => [$this->payload($customer, ['sale_date' => now()->addDay()->toDateString()]), 'sale_date'],
            'forma de pago inválida' => [$this->payload($customer, ['payment_type' => 'canje']), 'payment_type'],
            'crédito sin cuotas' => [$this->payload($customer, ['payment_type' => 'credit']), 'installments'],
            'demasiadas cuotas' => [$this->payload($customer, $this->credit(['installments' => 13])), 'installments'],
            'días fuera de rango' => [$this->payload($customer, $this->credit(['interval_days' => 400])), 'interval_days'],
            'sin items' => [$this->payload($customer, ['items' => []]), 'items'],
            'producto repetido' => [$this->payload($customer, ['items' => [$line(), $line()]]), 'items.1.product_id'],
            'cantidad cero' => [$this->payload($customer, ['items' => [$line(null, 0)]]), 'items.0.quantity'],
            'precio negativo' => [$this->payload($customer, ['items' => [$line(null, 1, -1)]]), 'items.0.unit_price'],
            'precio con 3 decimales' => [$this->payload($customer, ['items' => [$line(null, 1, '1.005')]]), 'items.0.unit_price'],
        ];

        foreach ($cases as $label => [$payload, $field]) {
            $this->admin()->post(route('sales.store'), $payload)->assertSessionHasErrors($field, "Caso: {$label}");
        }

        $this->assertSame(0, Sale::count());
    }

    public function test_total_cero_se_rechaza(): void
    {
        $this->admin()->post(route('sales.store'), $this->payload($this->customer(), [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '0']],
        ]))->assertSessionHasErrors('sale');
        $this->assertSame(0, Sale::count());
    }

    // ---- Cobranzas -----------------------------------------------------------

    private function creditSale(string $total = '100', int $n = 3): Sale
    {
        $this->admin()->post(route('sales.store'), $this->payload($this->customer('100000', (string) random_int(10000000, 99999999)), $this->credit([
            'installments' => $n,
            'items' => [['product_id' => $this->product->id, 'quantity' => '1', 'unit_price' => $total]],
        ])))->assertSessionHasNoErrors();

        return Sale::query()->latest('id')->firstOrFail();
    }

    /** @param array<string, mixed> $o */
    private function pay(Sale $sale, string $amount, array $o = []): void
    {
        $this->post(route('collections.store'), array_merge([
            'sale_id' => $sale->id, 'collection_date' => now()->toDateString(), 'amount' => $amount, 'method' => 'cash',
        ], $o));
    }

    public function test_el_pago_se_aplica_a_las_cuotas_mas_antiguas_primero(): void
    {
        $sale = $this->creditSale('90', 3); // 30 + 30 + 30
        $this->pay($sale, '45');

        $this->assertSame(['30.00', '15.00', '0.00'], $sale->installments()->get()->map(fn ($i) => (string) $i->paid_amount)->all());
        $collection = Collection::firstOrFail();
        $this->assertSame(sprintf('R-%06d', $collection->id), $collection->number);
        $this->assertSame(2, $collection->allocations()->count());

        $this->pay($sale, '45');
        $this->assertSame(['30.00', '30.00', '30.00'], $sale->installments()->get()->map(fn ($i) => (string) $i->paid_amount)->all());
    }

    public function test_no_se_cobra_mas_que_el_saldo_ni_montos_invalidos(): void
    {
        $sale = $this->creditSale('90', 3);

        $this->pay($sale, '90.01');
        $this->assertSame(0, Collection::count());

        foreach (['0', '-5', 'abc', '10.123'] as $bad) {
            $this->pay($sale, $bad);
        }
        $this->post(route('collections.store'), ['sale_id' => $sale->id, 'collection_date' => now()->addDay()->toDateString(), 'amount' => '10', 'method' => 'cash'])
            ->assertSessionHasErrors('collection_date');
        $this->post(route('collections.store'), ['sale_id' => $sale->id, 'collection_date' => now()->toDateString(), 'amount' => '10', 'method' => 'bitcoin'])
            ->assertSessionHasErrors('method');
        $this->assertSame(0, Collection::count());

        $this->pay($sale, '90.00');
        $this->assertSame(1, Collection::count());
        $this->pay($sale, '0.01'); // ya no queda saldo
        $this->assertSame(1, Collection::count());
    }

    public function test_no_se_cobra_una_venta_al_contado_ni_anulada(): void
    {
        $this->admin()->post(route('sales.store'), $this->payload($this->customer()));
        $cash = Sale::firstOrFail();
        $this->pay($cash, '10');

        $credit = $this->creditSale('90', 3);
        $this->post(route('sales.annul', $credit), ['reason' => 'Venta duplicada']);
        $this->pay($credit, '10');

        $this->assertSame(0, Collection::count());
    }

    public function test_anular_cobranza_restituye_el_saldo_y_se_puede_anular_la_venta(): void
    {
        $sale = $this->creditSale('90', 3);
        $this->pay($sale, '50');
        $collection = Collection::firstOrFail();

        // Con cobranzas vigentes la venta no se anula.
        $this->post(route('sales.annul', $sale), ['reason' => 'Intento con pagos'])->assertSessionHasErrors('reason');
        $this->assertSame('completed', $sale->refresh()->status);

        $this->post(route('collections.annul', $collection), ['reason' => 'Pago mal registrado'])->assertSessionHas('success');
        $this->assertSame(['0.00', '0.00', '0.00'], $sale->installments()->get()->map(fn ($i) => (string) $i->paid_amount)->all());
        $this->post(route('collections.annul', $collection), ['reason' => 'Otra vez más'])->assertSessionHasErrors('reason');

        $this->post(route('sales.annul', $sale), ['reason' => 'Ahora sí se anula'])->assertSessionHas('success');
        $this->assertSame('50.000', $this->stock());
    }

    public function test_permisos_de_cobranzas(): void
    {
        $sale = $this->creditSale('90', 3);

        // Encargado de cobranzas registra pero no anula; el cajero ve y registra pero no anula.
        $this->actingAs($this->userWithRole(RoleName::EncargadoCobranzas));
        $this->pay($sale, '10');
        $collection = Collection::firstOrFail();
        $this->post(route('collections.annul', $collection), ['reason' => 'Sin permiso'])->assertForbidden();

        // Encargado de almacén (planta): sin cobranzas ni créditos; sí registra ventas (CI).
        $this->actingAs($this->userWithRole(RoleName::EncargadoAlmacen));
        $this->get(route('collections.index'))->assertForbidden();
        $this->get(route('sales.index'))->assertOk(); // el almacén (planta) registra los CI
        $this->get(route('credits.index'))->assertForbidden();
        $this->get(route('statements.index'))->assertForbidden();

        // Cajero: puede ver ventas pero no crearlas ni anularlas.
        $this->actingAs($this->userWithRole(RoleName::Cajero));
        $this->get(route('sales.index'))->assertOk();
        $this->post(route('sales.store'), $this->payload($this->customer('1', '77777777')))->assertForbidden();
        $this->post(route('sales.annul', $sale), ['reason' => 'Sin permiso'])->assertForbidden();
        $this->assertSame(1, Collection::count());
    }

    // ---- Cartera y estado de cuenta ------------------------------------------

    public function test_cartera_detecta_vencidas_y_totaliza(): void
    {
        $customer = $this->customer('100000');
        $this->admin()->post(route('sales.store'), $this->payload($customer, $this->credit([
            'sale_date' => now()->subDays(60)->toDateString(), 'installments' => 2, 'interval_days' => 20,
        ])))->assertSessionHasNoErrors(); // 50 vence hace 40 días, 50 hace 20 días

        $this->get(route('credits.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('totals.pending', '100.00')->where('totals.overdue', '100.00')->has('credits.data', 1));
        $this->get(route('credits.index', ['state' => 'overdue']))->assertInertia(fn ($p) => $p->has('credits.data', 1));
        $this->get(route('credits.index', ['state' => 'paid']))->assertInertia(fn ($p) => $p->has('credits.data', 0));
        $this->get(route('credits.index', ['sort' => 'pending; drop', 'direction' => 'x']))->assertOk();

        $sale = Sale::firstOrFail();
        $this->pay($sale, '50');
        $this->get(route('credits.index'))->assertInertia(fn ($p) => $p->where('totals.pending', '50.00')->where('totals.overdue', '50.00'));
        $this->pay($sale, '50');
        $this->get(route('credits.index', ['state' => 'paid']))->assertInertia(fn ($p) => $p->has('credits.data', 1));
    }

    public function test_estado_de_cuenta_acumula_saldo_y_excluye_anulados(): void
    {
        $customer = $this->customer('100000');
        $this->admin();
        $this->post(route('sales.store'), $this->payload($customer, $this->credit(['sale_date' => now()->subDays(10)->toDateString(), 'installments' => 2])));
        $sale = Sale::firstOrFail();
        $this->pay($sale, '30', ['collection_date' => now()->subDays(5)->toDateString()]);
        $this->pay($sale, '20', ['collection_date' => now()->subDays(2)->toDateString()]);
        $mistake = Collection::query()->latest('id')->firstOrFail();
        $this->post(route('collections.annul', $mistake), ['reason' => 'Pago mal registrado']);

        // Otra venta anulada: no debe aparecer.
        $this->post(route('sales.store'), $this->payload($customer, $this->credit()));
        $this->post(route('sales.annul', Sale::query()->latest('id')->firstOrFail()), ['reason' => 'Venta de prueba']);

        $this->get(route('statements.index', ['customer' => $customer->id]))->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('statement.summary.charged', '100.00')
                ->where('statement.summary.paid', '30.00')
                ->where('statement.summary.balance', '70.00')
                ->where('statement.entries.0.balance', '100.00')
                ->where('statement.entries.1.balance', '70.00')
                ->has('statement.entries', 2)
                ->has('statement.installments', 2));

        $this->get(route('statements.index'))->assertOk()->assertInertia(fn ($p) => $p->where('statement', null)->has('customers', 1));
        $this->get(route('statements.index', ['customer' => 99999]))->assertOk()->assertInertia(fn ($p) => $p->where('statement', null));
    }

    public function test_listados_y_detalle_cargan(): void
    {
        $sale = $this->creditSale('90', 3);
        $this->pay($sale, '10');

        $this->get(route('sales.index', ['search' => 'Cliente', 'status' => 'completed', 'payment_type' => 'credit']))
            ->assertInertia(fn ($p) => $p->component('Sales/Index')->has('sales.data', 1));
        $this->get(route('sales.index', ['sort' => 'x;DROP']))->assertOk();
        $this->get(route('sales.show', $sale))->assertInertia(fn ($p) => $p->component('Sales/Show')->has('sale.installments', 3)->has('sale.items', 1));
        $this->get(route('collections.index', ['status' => 'active']))->assertInertia(fn ($p) => $p->component('Collections/Index')->has('collections.data', 1));
        $this->get(route('collections.create', ['sale' => $sale->id]))->assertInertia(fn ($p) => $p->component('Collections/Form')->where('selectedSale', $sale->id)->has('sales', 1));
        $this->get(route('sales.create'))->assertInertia(fn ($p) => $p->component('Sales/Form')->where('credit.max_installments', 12));
    }
}
